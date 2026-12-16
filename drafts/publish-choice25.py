import ftplib,ssl,io,os,json,tempfile,pathlib,subprocess,re,time
from urllib.request import Request,urlopen
from urllib.error import HTTPError,URLError
def once(s,a,b,label):
    assert s.count(a)==1,(label,s.count(a))
    return s.replace(a,b,1)
def match(s,p,label):
    hits=list(re.finditer(p,s,re.M|re.S))
    assert len(hits)==1,(label,len(hits))
    return hits[0].group(0)
def http(path,expected=200):
    for attempt in range(3):
        try:
            with urlopen(Request(origin+'/moment/'+path+('?' if '?' not in path else '&')+'familycheck='+str(time.time_ns()),headers={'Cache-Control':'no-cache'}),timeout=15) as r:
                assert r.status==expected
                return r.read()
        except HTTPError as e:
            if e.code==expected:return e.read()
            raise
        except (URLError,TimeoutError):
            if attempt==2:raise
origin='https://'+'нумерология-онлайн.рф'.encode('idna').decode()
gen=pathlib.Path('drafts/moment-choice25.php').read_bytes()
fixture=pathlib.Path('drafts/moment-choice25-test.php').read_bytes()
rows=json.loads(gen.decode().split("<<<'JSON'\n",1)[1].split('\nJSON;',1)[0])
with ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=40) as f:
    f.connect('server172.hosting.reg.ru',21)
    f.login(os.environ['FTP_USER'],os.environ['FTP_PASSWORD']);f.prot_p()
    home=f.pwd().rstrip('/')
    base=home+'/private/numi-account-20261031/'
    def read(p):
        b=io.BytesIO();f.retrbinary('RETR '+p,b.write);return b.getvalue()
    def opt(p):
        try:return read(p)
        except ftplib.error_perm as e:
            if str(e).startswith('550'):return None
            raise
    def put(p,d):
        f.storbinary('STOR '+p,io.BytesIO(d));assert read(p)==d,'READBACK'
    assert opt(base+'moment-choice25-sales-enabled') is None,'CHOICE_ALREADY_OPEN'
    livecat=http('questions.json')
    web=None
    for candidate in ['xn--c1adkkdfjbp1a4l.online',origin.split('//',1)[1]]:
        root=home+'/www/'+candidate+'/moment/'
        if opt(root+'questions.json')==livecat:web=root;break
    assert web,'WEBROOT_UNVERIFIED'
    cat=json.loads(livecat)
    assert [(q['id'],q['title'],q['mode']) for q in cat['questions'] if q['category']=='choice']==[(q['id'],q['title'],q['mode']) for q in rows]
    print('CHOICE_LIVE_CATALOG_CONFIRMED',flush=True)
    original_status=json.loads(http('sales-status.php'))
    assert original_status.get('ok') is True and not original_status.get('choice25'),'STATUS_BEFORE'
    old={base+n:read(base+n) for n in ['moment-love-paid.php','store.php','fulfillment.php']}
    old.update({web+n:read(web+n) for n in ['moment.js','index.html','sales-status.php','paid-save.php']})
    old[base+'moment-choice25.php']=opt(base+'moment-choice25.php')
    assert old[base+'moment-choice25.php'] is None,'CHOICE_GENERATOR_ALREADY_EXISTS'
    old[web+'choice-answer.php']=opt(web+'choice-answer.php')
    assert old[web+'choice-answer.php'] is None,'CHOICE_OWNER_ALREADY_EXISTS'
    new={}
    paid=old[base+'moment-love-paid.php'].decode()
    a='function momPaidResourceEnabled(string $resource): bool {'
    paid=once(paid,a,"require_once __DIR__.'/moment-choice25.php';\n\n"+a,'INCLUDE')
    a="    if(str_starts_with($resource,'moment:future-'))return momFutureEnabled()&&momPaidParse($resource)!==null;"
    paid=once(paid,a,a+'\n'+a.replace('future-','choice-').replace('momFuture','momChoice'),'GATE')
    a='    if(momFutureQuestionId($id))return momFutureQuestions()[$id]??null;'
    paid=once(paid,a,a+"\n    if(momChoiceQuestionId($id))return momChoiceQuestion($id)['title'];",'TITLE')
    block=match(paid,r"^    if\(preg_match\('/\^moment:\(future-.*?^    \}",'PARSE')
    paid=once(paid,block,block+'\n'+block.replace('future-','choice-').replace('momFuture','momChoice'),'PARSE_COPY')
    i=paid.index('function momPaidResolve(');j=paid.index('function momPaidReady(',i)
    part=paid[i:j];a="momFutureQuestionId($input['question_id']??null)"
    part=once(part,a,a+"||momChoiceQuestionId($input['question_id']??null)",'RESOLVE')
    paid=paid[:i]+part+paid[j:]
    block=match(paid,r"^    if\(str_starts_with\(\$resource,'moment:future-'\)\)\{.*?^    \}",'READY')
    paid=once(paid,block,block+'\n'+block.replace('future-','choice-').replace('momFuture','momChoice'),'READY_COPY')
    block=match(paid,r"^        elseif\(momFutureQuestionId\(\$p\['id'\]\)\)\{.*?^        \}",'GENERATION')
    clone=block.replace('momFuture','momChoice').replace('moment-future25.php','moment-choice25.php')
    clone,n=re.subn(r"momChoiceGenerate\(\$p\['id'\],\s*\$p\['self'\],\s*\$p\['date'\],\s*\$title\)",r"momChoiceGenerate($p['id'],$p['self'],$p['date'])",clone)
    assert n==1,'CHOICE_GENERATION_SIGNATURE'
    paid=once(paid,block,block+'\n'+clone,'GENERATE_COPY')
    i=paid.index('function momPaidPurchase(');part=paid[i:]
    a=match(part,r"^    if\(momWorkQuestionId\(\$input\['question_id'\]\?\?null\)\)\{",'PURCHASE')
    b="    if(momChoiceQuestionId($input['question_id']??null)){\n        if(!momChoiceEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');\n    }elseif(momWorkQuestionId($input['question_id']??null)){"
    paid=paid[:i]+once(part,a,b,'BUY')
    new[base+'moment-love-paid.php']=paid.encode()
    for name,var in [('store.php',"$quote['resource_id']"),('fulfillment.php','$resource')]:
        a=f"str_starts_with({var},'moment:future-')"
        new[base+name]=once(old[base+name].decode(),a,a+'||'+a.replace('future-','choice-'),name).encode()
    owner=read(web+'future-answer.php').decode()
    own=owner.replace('future-','choice-').replace("'future'","'choice'").replace('moment-future25.php','moment-choice25.php').replace('momFutureGenerate($id,$birth,$asOf,$question[\'title\'])','momChoiceGenerate($id,$birth,$asOf)')
    assert 'naTestOwner($account)' in own and 'momChoiceGenerate($id,$birth,$asOf)' in own and 'momFutureGenerate(' not in own,'OWNER_CLONE'
    new[web+'choice-answer.php']=own.encode()
    status=old[web+'sales-status.php'].decode()
    a="'family_ids'=>(naRealWalletGate(naRealWalletConfig())?momFamilySaleIds():[])"
    status=once(status,a,a+",'choice25'=>(naRealWalletGate(naRealWalletConfig())&&momChoiceEnabled())",'STATUS')
    new[web+'sales-status.php']=status.encode()
    js=old[web+'moment.js'].decode()
    for a,b,label in [
       ('let familySaleIds=new Set();','let familySaleIds=new Set();\n  let choice25Sales=false;','STATE'),
       ("(group.dataset.category==='future'&&future25Sales)","(group.dataset.category==='future'&&future25Sales)||(group.dataset.category==='choice'&&choice25Sales)",'AVAILABLE'),
       ("(active==='future'&&(ownerMode||future25Sales))","(active==='future'&&(ownerMode||future25Sales))||(active==='choice'&&(ownerMode||choice25Sales))",'FORM'),
       ("q.category==='future'?future25Sales:","q.category==='choice'?choice25Sales:q.category==='future'?future25Sales:",'BUY'),
       ("familySaleIds=new Set(status?.ok===true&&Array.isArray(status.family_ids)?status.family_ids:[]);","familySaleIds=new Set(status?.ok===true&&Array.isArray(status.family_ids)?status.family_ids:[]);\n      choice25Sales=status?.ok===true&&status?.choice25===true;",'STATUS_READ'),
       ("      familySaleIds=new Set();","      familySaleIds=new Set();\n      choice25Sales=false;",'STATUS_RESET')
    ]:js=once(js,a,b,label)
    js=js.replace("['love','money','self','future','men','family','work'].includes(","['love','money','self','future','men','family','work','choice'].includes(")
    # Copy the existing Future self-mode handler exactly, changing only the endpoint and function name.
    a=js.index('function toggleWorkOwner(');b=js.index('function toggleMoneyPilot(',a)
    block=js[a:b]
    assert block.count('./work-answer.php')==1 and block.count('function toggleWorkOwner(')==1,'OWNER_JS'
    clone=block.replace('toggleWorkOwner','toggleChoiceOwner').replace('./work-answer.php','./choice-answer.php')
    js=js[:b]+clone+js[b:]
    a=js.index("if((ownerMode||future25Sales)&&q.category==='future'){")
    b=js.index('}else if(',a)
    block=js[a:b]
    clone=block.replace('future25Sales','choice25Sales').replace("q.category==='future'","q.category==='choice'").replace('toggleFutureOwner','toggleChoiceOwner')
    assert 'toggleChoiceOwner' in clone and 'choice25Sales' in clone,'CHOICE_RENDER'
    js=js[:a]+clone+'}else '+js[a:]
    new[web+'moment.js']=js.encode()
    html,n=re.subn(r'(src="\./moment\.js\?v=)[^"]+(")',r'\g<1>choice25-20261216\2',old[web+'index.html'].decode())
    assert n==1,'CACHE'
    new[web+'index.html']=html.encode()
    save=old[web+'paid-save.php'].decode()
    a="str_starts_with($p['id'],'future-')"
    new[web+'paid-save.php']=once(save,a,a+'||'+a.replace('future-','choice-'),'SAVE').encode()
    new[base+'moment-choice25.php']=gen
    with tempfile.TemporaryDirectory() as td:
        root=pathlib.Path(td)
        for name in ['moment-love001.php','intimacy-live.php']:
            (root/name).write_bytes(read(base+name))
        (root/'moment-choice25-test.php').write_bytes(fixture)
        for p,data in new.items():
            n=p.rsplit('/',1)[1];(root/n).write_bytes(data)
            if n.endswith('.php'):subprocess.run(['php','-l',str(root/n)],check=True)
            if n.endswith('.js'):subprocess.run(['node','--check',str(root/n)],check=True)
        subprocess.run(['php',str(root/'moment-choice25-test.php')],check=True)
    print('CHOICE_PREVIEW_PREFLIGHT_OK',len(new),flush=True)
    stamp=os.environ['GITHUB_RUN_ID']+'-'+os.environ.get('GITHUB_RUN_ATTEMPT','1')
    backup=home+'/private/numi-choice25-backup-'+stamp;f.mkd(backup)
    for p in new:
        if old[p] is not None:put(backup+'/'+p.rsplit('/',1)[1]+'.bak',old[p])
    marker=base+'moment-choice25-sales-enabled'
    activation=b'choice25-v1'
    marker_tmp=marker+'.choice-stage-'+stamp
    staged={};promoted=[];activated=False
    try:
        for p,data in new.items():
            staged[p]=p+'.choice-stage-'+stamp;put(staged[p],data)
        for p in new:assert opt(p)==old[p],'CONCURRENT_EDIT '+p.rsplit('/',1)[1]
        assert opt(base+'moment-choice25-sales-enabled') is None
        order=[base+'moment-choice25.php']+[p for p in new if p!=base+'moment-choice25.php']
        for p in order:
            assert opt(p)==old[p],'CONCURRENT_EDIT '+p.rsplit('/',1)[1]
            f.rename(staged[p],p);promoted.append(p);assert read(p)==new[p],'PROMOTE_READBACK'
        after=json.loads(http('sales-status.php'))
        assert after==dict(original_status,choice25=False),'UNEXPECTED_PUBLIC_STATUS_CHANGE'
        assert http('moment.js')==new[web+'moment.js'] and http('index.html')==new[web+'index.html'],'HTTPS_MISMATCH'
        guest=json.loads(http('choice-answer.php',403))
        assert guest.get('ok') is False and guest.get('error') in ('OWNER_LOGIN_REQUIRED','LOGIN_REQUIRED'),'OWNER_GATE'
        assert opt(base+'moment-choice25-sales-enabled') is None
        put(marker_tmp,activation)
        assert opt(marker) is None,'ACTIVATION_CONFLICT'
        f.rename(marker_tmp,marker);activated=True
        assert read(marker)==activation,'ACTIVATION_READBACK'
        live=json.loads(http('sales-status.php'))
        assert live==dict(original_status,choice25=True),'PUBLIC_ACTIVATION_MISMATCH'
        print('CHOICE_ALL_25_PUBLIC_OK',flush=True)
    except BaseException:
        if activated and opt(marker)==activation:f.delete(marker)
        for p in reversed(promoted):
            if read(p)!=new[p]:
                print('ROLLBACK_SKIPPED_CONCURRENT_EDIT',p.rsplit('/',1)[1]);continue
            if old[p] is None:f.delete(p)
            else:
                put(p+'.restore-'+stamp,old[p]);f.rename(p+'.restore-'+stamp,p)
                assert read(p)==old[p]
        raise
    finally:
        for p in [*staged.values(),marker_tmp]:
            try:f.delete(p)
            except ftplib.error_perm:pass
