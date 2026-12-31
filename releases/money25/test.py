#!/usr/bin/env python3
"""Offline synthetic regression checks; no FTP, real database, or AI requests."""
from pathlib import Path
import importlib.util
import json
import subprocess
import tempfile
import prepare

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[1]
spec=importlib.util.spec_from_file_location("previous",HERE.parent/"money001-sales"/"prepare.py")
previous=importlib.util.module_from_spec(spec)
spec.loader.exec_module(previous)

def previous_web_source(name):
    source=(REPO/"moment"/name).read_text(encoding="utf-8")
    for old,new in previous.OPS["web/"+name]:
        source=prepare.replace_once(source,old,new,name)
    return source

with tempfile.TemporaryDirectory(prefix="money25-fixture-") as tmp:
    root=Path(tmp)
    private=root/"private";web=root/"web"
    private.mkdir();web.mkdir()
    # Synthetic post-money001 PHP baseline with the exact previous patch
    # anchors. The production wallet code itself is NOT included in this CI.
    old=previous.OPS["private/moment-love-paid.php"]
    paid="<?php\n"+old[0][1]+"""
    return ['love-001'=>'Synthetic love question'];
}
"""+old[1][1]+"""
    return null;
}
"""+old[2][1]+"""
    throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
}
"""+old[3][1]+"""
    return false;
}
function momPaidEnsure(string $resource,?callable $generate=null):string {
    """+old[4][1]+"""throw new RuntimeException('REAL_MATERIAL_NOT_READY');"""+old[5][1]+"""
    if(!is_string($title))throw new RuntimeException('MISSING_TITLE');
"""+old[6][1]+"""
    return $answer;
}
function momPaidMaterial(string $resource):array {
    $p=momPaidParse($resource);
    """+old[7][1]+"""
    return ['title'=>$title,'answer'=>$text];
}
function momPaidPurchase(array $input):void {
"""+old[8][1]+"""
}
"""
    (private/"moment-love-paid.php").write_text(paid,encoding="utf-8")
    (private/"store.php").write_text("<?php\nfunction fakeStore($quote){return (true&&(true"+previous.OPS["private/store.php"][0][1]+";}\n",encoding="utf-8")
    (private/"fulfillment.php").write_text("<?php\nfunction fakeMaterial($code,$resource){"+previous.OPS["private/fulfillment.php"][0][1]+"return momPaidMaterial($resource);}return [];}\n",encoding="utf-8")
    # Use genuine checked-in pre-release frontend and the prior patch, so
    # the complete JS rather than isolated fragments gets syntax checked.
    (web/"moment.js").write_text(previous_web_source("moment.js"),encoding="utf-8")
    status="<?php\ntry {\n    $live=true;\n    "+previous.OPS["web/sales-status.php"][0][1]+"\n}catch(Throwable $e){naReply(200,"+previous.OPS["web/sales-status.php"][1][1]+");}\n"
    (web/"sales-status.php").write_text(status,encoding="utf-8")
    save="<?php\nfunction fakeSave($p,$material,$format){\n"+previous.OPS["web/paid-save.php"][0][1]+";return $text;}\n"
    (web/"paid-save.php").write_text(save,encoding="utf-8")
    (web/"money-owner.php").write_text((REPO/"moment"/"money-owner.php").read_text(encoding="utf-8"),encoding="utf-8")
    (web/"index.html").write_text('<script src="./moment.js?v=money001-sales-v1"></script><link href="./moment.css?v=money001-sales-v1">',encoding="utf-8")
    # Minimal synthetic base engine. No author bank or private prompt.
    (private/"moment-money001.php").write_text("""<?php
function naCatalogDate($v) {
    if(!is_string($v)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',$v))return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    return $d&&$d->format('Y-m-d')===$v?$v:null;
}
function momLoveDate($v){if(!naCatalogDate($v))throw new InvalidArgumentException('INVALID_DATE');return array_map('intval',explode('-',$v));}
function momLoveR9($v){return (($v-1)%9)+1;}
function naMaterialJson($path){
    preg_match('/energy-(\\d+)\\.json$/',$path,$m);
    $e=(int)$m[1];return ['id'=>$e,'sections'=>['impression'=>['paragraphs'=>['SYNTH_LEFT_'.$e]],'trueSelf'=>['paragraphs'=>['SYNTH_TOP_'.$e]]]];
}
function naMaterialParagraphs($v){return $v;}
function momMoney001Messages($birth,$date,$today){
    momLoveDate($birth);momLoveDate($date??$today);
    if($birth>$today||($date!==null&&$date<$today))throw new InvalidArgumentException('INVALID_DATE');
    return [['role'=>'system','content'=>"Синтетический тест. Ответь строго на вопрос «ТЕСТОВЫЙ ВОПРОС».\\n\\nСначала осмысли общий характер года, затем тестовая инструкция.\\n\\nСинтетическое правило стиля."],
      ['role'=>'user','content'=>json_encode(['вопрос'=>'FIRST','показатели'=>['личный_год_1_9'=>4,'личный_месяц_1_9'=>8,'показатели_матрицы_1_22'=>['день_рождения'=>6,'месяц_рождения'=>4,'общее_предназначение'=>9]]],JSON_UNESCAPED_UNICODE)]];
}
function momMoney001Generate($birth,$date,$today){return 'FIRST_ENGINE';}
function niCloudCall($messages,$limit,$model,$validator){$GLOBALS['calls']++;return $messages[1]['content'];}
function momPaidRead($resource){return 'SYNTHETIC_ANSWER';}
""",encoding="utf-8")
    (private/"moment-love001.php").write_text("<?php function momLoveGenerate(...$args){return 'LOVE_ENGINE';}",encoding="utf-8")
    (private/"intimacy-live-config.php").write_text("<?php // synthetic, no credentials",encoding="utf-8")
    (private/"moment-money001-sales-enabled").write_text("money001-v1")
    purpose=root/"numi-life-sources-20261116";purpose.mkdir()
    (purpose/"general.json").write_text(json.dumps({"scope":"general","readings":{str(n):f"SYNTH_PURPOSE_{n}" for n in range(1,23)}}))
    days=root/"numi-personal-day-v20261130";days.mkdir()
    (days/"bank.json").write_text(json.dumps({str(n):{str(p):{"text":f"SYNTH_DAY_{n}_{p}","todayNeed":[],"todayAvoid":[]} for p in range(1,32)} for n in range(1,23)}))
    before=(private/"moment-money001.php").read_bytes()
    prepare.stage(private,web)
    assert (private/"moment-money001.php").read_bytes()==before
    assert not (private/"moment-money25-sales-enabled").exists()
    test=root/"test.php"
    test.write_text("""<?php
declare(strict_types=1);
$dir=$argv[1];
require_once $dir.'/moment-money001.php';
require_once $dir.'/moment-love-paid.php';
require_once $dir.'/moment-money25.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);}
$GLOBALS['calls']=0;
$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
$future=(new DateTimeImmutable($today))->modify('+1 month')->format('Y-m-d');
$questions=momMoney25Questions();
check(count($questions)===25,'COUNT');
check(momMoneyPaidEnabled()&&!momMoney25Enabled(),'NEW_SALES_CLOSED');
check(momMoney25PreviewReady(),'PREVIEW_READY');
$first='moment:money-001:1990-04-15:'.$future;
check(momPaidResourceEnabled($first)&&momPaidEnsure($first)==='FIRST_ENGINE','FIRST_UNCHANGED');
foreach($questions as $id=>$title){
  $input=['question_id'=>$id,'birth_date'=>'1990-04-15','question_date'=>$future];
  $resource=momPaidResolve($input);
  check($resource==='moment:'.$id.':1990-04-15:'.$future,'RESOURCE_'.$id);
  check(momPaidParse($resource)['id']===$id,'PARSE_'.$id);
  check(momPaidTitle($id)===$title,'TITLE_'.$id);
  if($id==='money-001')continue;
  check(!momPaidResourceEnabled($resource),'CLOSED_'.$id);
  $messages=momMoney25Messages($id,'1990-04-15',$future,$today);
  $payload=json_decode($messages[1]['content'],true);
  check($payload['вопрос']===$title,'QUESTION_'.$id);
  check(!str_contains($messages[0]['content'],'ТЕСТОВЫЙ ВОПРОС'),'OLD_QUESTION_'.$id);
  $context=$payload['показатели'];
  check($context['личный_год_1_9']===4&&$context['личный_месяц_1_9']===8,'PERIOD_'.$id);
  check($context['авторские_трактовки_матрицы']===['день_рождения'=>['SYNTH_LEFT_6'],'месяц_рождения'=>['SYNTH_TOP_4'],'общее_предназначение'=>'SYNTH_PURPOSE_9'],'AUTHOR_CONTEXT_'.$id);
  check(isset($context['дополнительный_анализ_дня'])===in_array($id,['money-002','money-009','money-017','money-025'],true),'DAY_SCOPE_'.$id);
}
check($GLOBALS['calls']===0,'NO_AI_DURING_READINESS');
foreach(['money-000','money-026','money-999','other-002'] as $bad){
  check(momPaidParse('moment:'.$bad.':1990-04-15:'.$future)===null,'REJECT_'.$bad);
}
check(momPaidParse('moment:money-002:1990-02-31:'.$future)===null,'INVALID_BIRTH');
$flag=$dir.'/moment-money25-sales-enabled';file_put_contents($flag,'money25-v1');
foreach($questions as $id=>$title){
  $resource='moment:'.$id.':1990-04-15:'.$future;
  $item=['product_code'=>'moment_question','availability'=>'FULFILLMENT_NOT_CONNECTED','resource_id'=>$resource];
  check(momPaidResourceEnabled($resource)&&momPaidReady($item),'READY_'.$id);
  momPaidPurchase(['question_id'=>$id]);
  if($id!=='money-001'){
    $data=json_decode(momPaidEnsure($resource),true);
    check($data['вопрос']===$title,'DISPATCH_'.$id);
  }
}
check($GLOBALS['calls']===24,'ONE_SYNTHETIC_CALL_PER_NEW_QUESTION');
unlink($flag);
check(momPaidResourceEnabled($first)&&!momPaidResourceEnabled('moment:money-025:1990-04-15:'.$future),'INDEPENDENT_ROLLBACK');
check(momPaidMaterial('moment:money-025:1990-04-15:'.$future)['title']===$questions['money-025'],'SAVED_TITLE_AFTER_CLOSE');
echo "MONEY25_CATALOG_CONTEXT_GATE_AND_DISPATCH_FIXTURES_OK\\n";
""",encoding="utf-8")
    subprocess.run(["php",str(test),str(private)],check=True)
    print("NO_PRODUCTION_WRITES_NO_REAL_MONEY_NO_REAL_MODEL")
