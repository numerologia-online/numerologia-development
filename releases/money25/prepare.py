#!/usr/bin/env python3
"""Stage money25 from verified money001 server/public snapshots.

No FTP, no network, no production writes, no credentials. The caller must
supply isolated copies of the live files in distinct staging directories.
The existing money001 engine and all existing interpretation sources are
read-only. A new, independent sales marker is deliberately NOT created.
"""
from pathlib import Path
import argparse
import hashlib
import json
import re
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
CATALOG = HERE.parents[1] / "moment" / "questions.json"
MONEY_ID = r"money-(?:00[1-9]|01[0-9]|02[0-5])"

def replace_once(text, old, new, label):
    if text.count(old) != 1:
        raise RuntimeError(f"Unexpected source version: {label}")
    return text.replace(old, new, 1)

def catalog():
    data = json.loads(CATALOG.read_text(encoding="utf-8"))
    rows = [{"id": q["id"], "title": q["title"]} for q in data["questions"]
            if q.get("category") == "money"]
    assert len(rows) == 25
    assert {q["id"] for q in rows} == {f"money-{n:03}" for n in range(1, 26)}
    return rows

def private_patches(paid, store, fulfillment):
    def edit(old, new, label):
        nonlocal paid
        paid = replace_once(paid, old, new, label)
    edit("function momPaidResourceEnabled(string $resource): bool {",
        """function momMoney25PreviewReady(): bool {
    return is_file(__DIR__.'/moment-money25.php')
        &&is_file(__DIR__.'/moment-money25-questions.json')
        &&is_file(dirname(__DIR__).'/numi-life-sources-20261116/general.json')
        &&is_file(dirname(__DIR__).'/numi-personal-day-v20261130/bank.json');
}
function momMoney25Enabled(): bool {
    $path=__DIR__.'/moment-money25-sales-enabled';
    return momMoneyPaidEnabled()&&momMoney25PreviewReady()&&is_file($path)&&trim((string)file_get_contents($path))==='money25-v1';
}
function momMoneyQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^""" + MONEY_ID + """$/D',$id)===1;
}
function momMoneyQuestionEnabled(string $id): bool {
    return $id==='money-001'?momMoneyPaidEnabled():(momMoneyQuestionId($id)&&momMoney25Enabled());
}
function momPaidResourceEnabled(string $resource): bool {""", "money gate declaration")
    edit("return str_starts_with($resource,'moment:money-001:')?momMoneyPaidEnabled():momPaidEnabled();",
         """if(str_starts_with($resource,'moment:money-')){
        $p=momPaidParse($resource);
        return $p!==null&&momMoneyQuestionEnabled($p['id']);
    }
    return momPaidEnabled();""", "resource-specific sales gate")
    edit("return $id==='money-001'?'Стоит ли сейчас делать крупную покупку?':(momPaidQuestions()[$id]??null);",
         """if($id==='money-001')return 'Стоит ли сейчас делать крупную покупку?';
    if(momMoneyQuestionId($id)){
        require_once __DIR__.'/moment-money25.php';
        return momMoney25Questions()[$id]??null;
    }
    return momPaidQuestions()[$id]??null;""", "canonical server title")
    edit("^moment:(money-001):", "^moment:("+MONEY_ID+"):", "money parse")
    edit("if(($input['question_id']??null)==='money-001'){\n        $self=",
         "if(momMoneyQuestionId($input['question_id']??null)){\n        $self=", "money resolve")
    edit("return 'moment:money-001:'.$self.':'.$date;",
         "return 'moment:'.$input['question_id'].':'.$self.':'.$date;", "resource identity")
    edit("if(str_starts_with($resource,'moment:money-001:')){",
         "if(str_starts_with($resource,'moment:money-')){", "money readiness branch")
    edit("&&momMoneyPaidEnabled()&&$p!==null&&$p['self']<=$today&&$p['date']>=$today",
         "&&$p!==null&&momMoneyQuestionEnabled($p['id'])&&$p['self']<=$today&&$p['date']>=$today", "readiness gate")
    edit("        }else{\n            require_once __DIR__.'/moment-love001.php';\n            $answer=momLoveGenerate",
         """        }elseif(momMoneyQuestionId($p['id'])){
            require_once __DIR__.'/moment-money25.php';
            $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
            $answer=momMoney25Generate($p['id'],$p['self'],$p['date']===$today?null:$p['date'],$today);
        }else{
            require_once __DIR__.'/moment-love001.php';
            $answer=momLoveGenerate""", "generation dispatcher")
    edit("if(($input['question_id']??null)==='money-001'){\n        if(!momMoneyPaidEnabled())",
         "if(momMoneyQuestionId($input['question_id']??null)){\n        if(!momMoneyQuestionEnabled($input['question_id']))", "purchase gate")
    # These are downstream routing checks, never authorization by prefix.
    store = replace_once(store, "str_starts_with($quote['resource_id'],'moment:money-001:')",
                         "str_starts_with($quote['resource_id'],'moment:money-')", "store readiness route")
    fulfillment = replace_once(fulfillment, "str_starts_with($resource,'moment:money-001:')",
                               "str_starts_with($resource,'moment:money-')", "saved material route")
    return paid, store, fulfillment

def web_patches(js, status, save, owner, index):
    def edit(old,new,label):
        nonlocal js
        js=replace_once(js,old,new,label)
    edit("ownerMode=false, loveSales=false, moneySales=false, salesChecked=false;",
         "ownerMode=false, loveSales=false, moneySales=false, money25Sales=false, money25Preview=false, salesChecked=false;", "state")
    edit("const available=(group.dataset.category==='love'&&loveSales)||(group.dataset.category==='money'&&moneySales);",
         "const available=(group.dataset.category==='love'&&loveSales)||(group.dataset.category==='money'&&(moneySales||money25Sales));", "category")
    edit("group.dataset.category==='money'&&moneySales?'1 вопрос доступен':",
         "group.dataset.category==='money'&&money25Sales?'25 вопросов доступны':group.dataset.category==='money'&&moneySales?'1 вопрос доступен':", "category count")
    edit("(q.id==='money-001'?'\\nПериод: ':'\\nДата рождения мужчины: ')",
         "(q.category==='money'?'\\nПериод: ':'\\nДата рождения мужчины: ')", "share period")
    edit("    if(!moneySales||ownerMode||!moneyForm)return;",
         "    if(!(q.id==='money-001'?moneySales:money25Sales)||ownerMode||!moneyForm)return;", "purchase UI gate")
    edit("if((ownerMode||moneySales) && q.id==='money-001'){\n        if(moneySales)b.classList.add('moment-money-sale-question');",
         """if(q.category==='money'&&q.mode==='self'&&(
          q.id==='money-001'?(ownerMode||moneySales):(money25Sales||(ownerMode&&money25Preview)))){
        if(q.id==='money-001'?moneySales:money25Sales)b.classList.add('moment-money-sale-question');""", "money buttons")
    edit("moneySales=response.ok&&status?.ok===true&&status?.money===true;",
         """moneySales=response.ok&&status?.ok===true&&status?.money===true;
      money25Sales=response.ok&&status?.ok===true&&status?.money25===true;
      money25Preview=response.ok&&status?.ok===true&&status?.money25_preview===true;""", "read server availability")
    edit("}catch(_){loveSales=false;moneySales=false;}",
         "}catch(_){loveSales=false;moneySales=false;money25Sales=false;money25Preview=false;}", "network failure closes new sales")
    edit("(moneySales?'Деньги и доход: 1 вопрос доступен.':'')",
         "(money25Sales?'Деньги и доход: 25 вопросов доступны.':moneySales?'Деньги и доход: 1 вопрос доступен.':'')", "footer count")
    edit("const response=await fetch('./money-owner.php',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});",
         "const response=await fetch('./money-owner.php?question_id='+encodeURIComponent(q.id),{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});", "question-specific owner readiness")

    status=replace_once(status,"    naReply(200,['ok'=>true,'love'=>$live,'money'=>$money]);",
        """    $preview=function_exists('momMoney25PreviewReady')&&momMoney25PreviewReady();
    $money25=$money&&$preview&&function_exists('momMoney25Enabled')&&momMoney25Enabled();
    naReply(200,['ok'=>true,'love'=>$live,'money'=>$money,'money25'=>$money25,'money25_preview'=>$preview]);""","public status")
    status=replace_once(status,"['ok'=>true,'love'=>false,'money'=>false]",
        "['ok'=>true,'love'=>false,'money'=>false,'money25'=>false,'money25_preview'=>false]","closed status fallback")
    save=replace_once(save,"$p['id']==='money-001'?", "str_starts_with($p['id'],'money-')?", "Telegram save period")

    # Preserve the existing owner gate and origin check. The new code is
    # never reachable from a non-owner HTTP request.
    owner=replace_once(owner,"    if($_SERVER['REQUEST_METHOD']==='GET'){",
        """    $id=$_GET['question_id']??'money-001';
    $newEngine=dirname($engine).'/moment-money25.php';
    if($_SERVER['REQUEST_METHOD']==='GET'){
        if(!is_string($id)||!preg_match('/^"""+MONEY_ID+"""$/D',$id))
            moneyPilotReply(400,['ok'=>false,'error'=>'INVALID_QUESTION']);
        if($id!=='money-001'&&!is_file($newEngine))
            moneyPilotReply(200,['ok'=>true,'owner'=>true,'ready'=>false,'stage'=>'engine']);""","owner GET")
    owner=replace_once(owner,"            moneyPilotReply(200,['ok'=>true,'owner'=>true,'ready'=>true,'stage'=>'calculation']);",
        """            if($id!=='money-001'){
                require_once $newEngine;
                $messages=momMoney25Messages($id,'1990-04-15',null,$today);
                if(count($messages)!==2)throw new RuntimeException('MONEY25_CALCULATION_INVALID');
            }
            moneyPilotReply(200,['ok'=>true,'owner'=>true,'ready'=>true,'stage'=>'calculation']);""","owner read-only probe")
    owner=replace_once(owner,"    if(!is_array($body)||($body['question_id']??null)!=='money-001')",
        "    if(!is_array($body)||!is_string($body['question_id']??null)||!preg_match('/^"+MONEY_ID+"$/D',$body['question_id']))","owner POST ID")
    owner=replace_once(owner,"    $answer=momMoney001Generate($birth,$date,$today);\n    moneyPilotReply(200,['ok'=>true,'question_id'=>'money-001','answer'=>$answer]);",
        """    $id=$body['question_id'];
    if($id==='money-001')$answer=momMoney001Generate($birth,$date,$today);
    else{
        if(!is_file($newEngine))moneyPilotReply(503,['ok'=>false,'error'=>'ENGINE_NOT_READY']);
        require_once $newEngine;
        $answer=momMoney25Generate($id,$birth,$date,$today);
    }
    moneyPilotReply(200,['ok'=>true,'question_id'=>$id,'answer'=>$answer]);""","owner generation")
    for asset in ("js","css"):
        old=f"./moment.{asset}?v=money001-sales-v1"
        index=replace_once(index,old,f"./moment.{asset}?v=money25-staged-v1",f"cache bust {asset}")
    return js,status,save,owner,index

def stage(private, web):
    private,web=Path(private).resolve(),Path(web).resolve()
    if private==web or private in web.parents or web in private.parents:
        raise RuntimeError("Separate staging directories required")
    if (private/"moment-money25-sales-enabled").exists():
        raise RuntimeError("New sales marker must not exist")
    pnames=["moment-love-paid.php","store.php","fulfillment.php"]
    wnames=["moment.js","sales-status.php","paid-save.php","money-owner.php","index.html"]
    original=(private/"moment-money001.php").read_bytes()
    read=lambda directory,names: [ (directory/n).read_text(encoding="utf-8") for n in names ]
    p=private_patches(*read(private,pnames))
    w=web_patches(*read(web,wnames))
    output={**{private/n:s for n,s in zip(pnames,p)},
            **{web/n:s for n,s in zip(wnames,w)},
            private/"moment-money25.php":(HERE/"money25.php").read_text(encoding="utf-8"),
            private/"moment-money25-questions.json":json.dumps(catalog(),ensure_ascii=False,indent=2)+"\n"}
    for n in ("moment-money25.php","moment-money25-questions.json"):
        if (private/n).exists():
            raise RuntimeError("New staged file already exists: "+n)
    # Check every changed PHP and JS in an isolated temporary directory
    # before writing any staged outputs. Never print private source.
    with tempfile.TemporaryDirectory() as tmp:
        for i,(path,source) in enumerate(output.items()):
            if path.suffix not in (".php",".js"):continue
            f=Path(tmp)/f"{i}{path.suffix}"
            f.write_text(source,encoding="utf-8")
            cmd=["php","-l",str(f)] if path.suffix==".php" else ["node","--check",str(f)]
            if subprocess.run(cmd,capture_output=True).returncode:
                raise RuntimeError("Syntax failed: "+path.name)
    for path,source in output.items():
        path.write_text(source,encoding="utf-8")
    assert hashlib.sha256((private/"moment-money001.php").read_bytes()).digest()==hashlib.sha256(original).digest()
    assert not (private/"moment-money25-sales-enabled").exists()
    print("MONEY25_STAGED_SYNTAX_OK_FIRST_ENGINE_UNCHANGED_SALES_CLOSED")

if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("private_staging",type=Path)
    parser.add_argument("web_staging",type=Path)
    args=parser.parse_args()
    stage(args.private_staging,args.web_staging)
