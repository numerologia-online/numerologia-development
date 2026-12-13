#!/usr/bin/env python3
"""Stage only Men section integration from freshly downloaded LIVE sources.
No network, no FTP, no writes to input directories, no GitHub Actions.
Usage: python3 drafts/stage-moment-men25.py LIVE_PRIVATE LIVE_MOMENT OUTPUT
OUTPUT must not exist. Activation JSON is separate; install only after owner checks.
"""
import json, pathlib, re, subprocess, sys
from pathlib import Path

def need(ok, label):
    if not ok: raise RuntimeError(label)
def once(s, a, b, label):
    need(s.count(a)==1, label + ': expected one live anchor')
    return s.replace(a,b,1)
def match_once(s, pattern, label):
    hits=list(re.finditer(pattern,s,re.M))
    need(len(hits)==1,label+': expected one live match')
    return hits[0]
def add_before(s, a, b, label):
    return once(s,a,b+a,label)

def main():
    private, web, out=map(Path,sys.argv[1:])
    need(not out.exists(),'OUTPUT_EXISTS')
    generator=Path(__file__).with_name('moment-men25.php').read_text(encoding='utf-8')
    questions=json.loads(generator.split("<<<'JSON'\n",1)[1].split('\nJSON;',1)[0])
    ids=[q['id'] for q in questions if q['planned_sale']]
    need(len(questions)==25 and len(set(q['id'] for q in questions))==25 and len(ids)==5,'MEN_CATALOG')
    def rd(root,name): return (root/name).read_text(encoding='utf-8')
    def extend_prefix(s,var,label):
        a=f"str_starts_with({var},'moment:love-')"
        return once(s,a,f"({a}||str_starts_with({var},'moment:men-'))",label)
    p={}
    s=rd(private,'moment-love-paid.php')
    s=add_before(s,'function momPaidResourceEnabled(string $resource): bool {',
        "require_once __DIR__.'/moment-men25.php';\n\n",'INCLUDE')
    a='function momPaidResourceEnabled(string $resource): bool {'
    s=once(s,a,a+"\n    if(str_starts_with($resource,'moment:men-')){ $p=momPaidParse($resource); return $p!==null&&momMenQuestionEnabled($p['id']); }",'RESOURCE_GATE')
    a='function momPaidTitle(string $id): ?string {'
    s=once(s,a,a+"\n    if(momMenQuestionId($id))return momMenQuestion($id)['title'];",'TITLE')
    a='moment:(love-(?:00[1-9]|01[0-9]|02[0-5])):'
    s=once(s,a,'moment:((?:love|men)-(?:00[1-9]|01[0-9]|02[0-5])):','PAIR_PARSE')
    a="    if(str_starts_with($resource,'moment:self-')){\n        $p=momPaidParse($resource);"
    s=add_before(s,a,"    if(str_starts_with($resource,'moment:men-')){\n        $p=momPaidParse($resource);\n        return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&$p!==null&&momMenQuestionEnabled($p['id']);\n    }\n",'READY')
    a="            $answer=momLoveGenerate($p['self'],$p['other'],$p['date'],$p['id'],$title);"
    s=once(s,a,"            $answer=momMenQuestionId($p['id'])?momMenGenerate($p['self'],$p['other'],$p['date'],$p['id']):momLoveGenerate($p['self'],$p['other'],$p['date'],$p['id'],$title);",'GENERATE')
    a="    if(momFutureQuestionId($input['question_id']??null)){"
    s=once(s,a,"    if(momMenQuestionId($input['question_id']??null)){\n        if(!momMenQuestionEnabled($input['question_id']))throw new RuntimeException('REAL_MATERIAL_NOT_READY');\n    }elseif(momFutureQuestionId($input['question_id']??null)){",'BUY_GATE')
    p['moment-love-paid.php']=s
    p['store.php']=extend_prefix(rd(private,'store.php'),"$quote['resource_id']",'STORE')
    p['fulfillment.php']=extend_prefix(rd(private,'fulfillment.php'),'$resource','FULFILLMENT')
    p['moment-men25.php']=generator

    w={}
    catalog=json.loads(rd(web,'questions.json'))
    old=catalog['questions']; prev=[q for q in old if q['category']=='men']
    need(len(prev)==25 and {q['id'] for q in prev}=={q['id'] for q in questions},'LIVE_CATALOG_IDS')
    by_id={q['id']:q for q in prev}
    new=[dict(by_id[q['id']],title=q['title']) for q in questions]
    pos=next(i for i,q in enumerate(old) if q['category']=='men')
    catalog['questions']=[q for q in old if q['category']!='men']
    catalog['questions'][pos:pos]=new
    for cat in catalog['categories']:
        if cat['id']=='men':cat['title']='Мужчины и отношения'
    need(len(old)==len(catalog['questions']),'CATALOG_SIZE')
    w['questions.json']=json.dumps(catalog,ensure_ascii=False,indent=2)+'\n'

    s=rd(web,'owner-ai.php')
    a="    if(($q['category']??null)==='love'&&($q['mode']??null)==='partner'){"
    i=s.index(a); j=s.index('\n    }',i)+len('\n    }')
    branch=s[i:j]
    need('momLoveGenerate(' in branch and 'omReply(200' in branch and '$birth>$asOf||$other>$asOf' in branch,'OWNER_ROUTE')
    clone=branch.replace("==='love'","==='men'").replace('moment-love001.php','moment-men25.php').replace("momLoveGenerate($birth,$other,$asOf,$id,(string)$q['title'])","momMenGenerate($birth,$other,$asOf,$id)")
    need('momMenGenerate(' in clone and 'momLoveGenerate(' not in clone,'OWNER_GENERATOR')
    w['owner-ai.php']=s[:i]+clone+'\n'+s[i:]

    s=rd(web,'sales-status.php')
    a=match_once(s,r"(?m)^[ \t]*naReply\(200,\['ok'=>true,'love'=>\$live[^\n]*\]\);",'STATUS')
    line=a.group(0)
    replacement=line[:line.rfind(']')]+",'men_ids'=>(naRealWalletGate(naRealWalletConfig())?momMenSaleIds():[])"+line[line.rfind(']'):]
    w['sales-status.php']=once(s,line,replacement,'SALES_JSON')

    s=rd(web,'moment.js')
    need('renderMomentAnswer(' in s and 'addMomentAnswerActions(' in s,'SHARED_ACTIONS_NOT_CURRENT')
    s=add_before(s,'  function updateTopicLabels(){','  let menSaleIds=new Set();\n','MEN_STATE')
    m=match_once(s,r"(?m)^([ \t]*const available=)([^;\n]+);",'CATEGORY_AVAILABLE')
    line=m.group(0)
    s=once(s,line,m.group(1)+'('+m.group(2)+")||(group.dataset.category==='men'&&menSaleIds.size>0);",'CATEGORY_FLAG')
    a=match_once(s,r"(?m)^[ \t]*loveSales=status\?\.ok===true&&status\?\.love===true;[ \t]*$",'STATUS_READ').group(0)
    s=once(s,a,a+"\n      menSaleIds=new Set(status?.ok===true&&Array.isArray(status.men_ids)?status.men_ids:[]);",'STATUS_IDS')
    a=match_once(s,r"(?m)^[ \t]*salesCheckFailed=true;[ \t]*$",'STATUS_ERROR').group(0)
    s=once(s,a,a+"\n      menSaleIds=new Set();",'STATUS_RESET')
    # The pair entry is shared with Love. Preserve all unrelated availability logic.
    a=match_once(s,r"(?m)^[ \t]*\}else if\(\(ownerMode\|\|loveSales\)\s*&&\s*q\.category==='love'\s*&&\s*q\.mode==='partner'\)\{",'PAIR_RENDER').group(0)
    s=once(s,a,"      }else if(q.category==='men'&&!ownerMode&&!menSaleIds.has(q.id)){\n        b.addEventListener('click',()=>showComingSoon(q.title));\n        list.append(b);\n"+a.replace("(ownerMode||loveSales) && q.category==='love'","((q.category==='love'&&(ownerMode||loveSales))||(q.category==='men'&&(ownerMode||menSaleIds.has(q.id))))").replace("(ownerMode||loveSales)&&q.category==='love'","((q.category==='love'&&(ownerMode||loveSales))||(q.category==='men'&&(ownerMode||menSaleIds.has(q.id))))"),'QUESTION_RENDER')
    need("q.category==='men'&&(ownerMode||menSaleIds.has(q.id))" in s,'PAIR_RENDER_REPLACEMENT')
    # showPairEntry has a partner-mode check; if the live variant is category-specific extend it explicitly.
    start=s.index('function showPairEntry('); end=s.index('\n  }',start)
    part=s[start:end]
    if "active==='love'" in part:
        part2=part.replace("active==='love'","(active==='love'||active==='men')")
        s=s[:start]+part2+s[end:]
    else:need("q.mode==='partner'" in part or "mode==='partner'" in part,'PAIR_FORM_UNKNOWN')
    w['moment.js']=s
    # Owner save already accepts every catalog ID since Dec 10, or extend old allowlist narrowly.
    s=rd(web,'owner-save.php')
    need('naTestOwner($account)' in s,'OWNER_SAVE_AUTH')
    a="&&($item['category']??null)==='love'"
    if a in s:w['owner-save.php']=once(s,a,"&&in_array(($item['category']??null),['love','men'],true)",'OWNER_SAVE')
    else:
        need("if(($item['id']??null)===$id){$q=$item;break;}" in s,'OWNER_SAVE_CATALOG')
    s=rd(web,'paid-save.php')
    need('momPaidParse(' in s and 'momPaidMaterial(' in s,'PAID_SAVE_SHARED')
    html=rd(web,'index.html')
    html,n=re.subn(r'(src="\./moment\.js\?v=)[^"]+(")',r'\g<1>men25-20261213\2',html)
    need(n==1,'CACHE_VERSION')
    w['index.html']=html
    # No output until all live anchors have been checked.
    out.mkdir()
    for folder,files in [('private',p),('moment',w)]:
        d=out/folder;d.mkdir()
        for name,value in files.items():(d/name).write_text(value,encoding='utf-8')
    (out/'activation-after-owner-review.json').write_text(json.dumps(ids)+'\n',encoding='utf-8')
    for f in out.rglob('*.php'):subprocess.run(['php','-l',str(f)],check=True)
    subprocess.run(['node','--check',str(out/'moment'/'moment.js')],check=True)
    print('STAGED ONLY: owner preview 25; public sales remain off until activation JSON is installed as moment-men-sales-enabled.json.')
if __name__=='__main__':main()

