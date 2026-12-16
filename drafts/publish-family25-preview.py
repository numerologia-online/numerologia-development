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
gen=pathlib.Path('drafts/moment-family25.php').read_bytes()
fixture=pathlib.Path('drafts/moment-family25-test.php').read_bytes()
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
    assert opt(base+'moment-family-sales-enabled.json') is None,'FAMILY_ALREADY_OPEN'
    livecat=http('questions.json')
    web=None
    for candidate in ['xn--c1adkkdfjbp1a4l.online',origin.split('//',1)[1]]:
        root=home+'/www/'+candidate+'/moment/'
        if opt(root+'questions.json')==livecat:web=root;break
    assert web,'WEBROOT_UNVERIFIED'
    cat=json.loads(livecat)
    assert [(q['id'],q['title'],q['mode']) for q in cat['questions'] if q['category']=='family']==[(q['id'],q['title'],q['mode']) for q in rows]
    print('FAMILY_LIVE_CATALOG_CONFIRMED',flush=True)
    original_status=json.loads(http('sales-status.php'))
    assert original_status.get('ok') is True and not original_status.get('family_ids'),'STATUS_BEFORE'
    old={base+n:read(base+n) for n in ['moment-love-paid.php','store.php','fulfillment.php']}
    old.update({web+n:read(web+n) for n in ['moment.js','index.html','owner-ai.php','sales-status.php','owner-save.php','paid-save.php']})
    old[base+'moment-family25.php']=opt(base+'moment-family25.php')
    assert old[base+'moment-family25.php'] is None,'FAMILY_GENERATOR_ALREADY_EXISTS'
    new={}
    paid=old[base+'moment-love-paid.php'].decode()
    a='function momPaidResourceEnabled(string $resource): bool {'
    paid=once(paid,a,"require_once __DIR__.'/moment-family25.php';\n\n"+a,'INCLUDE')
    a="    if(str_starts_with($resource,'moment:men-')){ $p=momPaidParse($resource); return $p!==null&&momMenQuestionEnabled($p['id']); }"
    paid=once(paid,a,a+'\n'+a.replace('men-','family-').replace('momMen','momFamily'),'GATE')
    a="    if(momMenQuestionId($id))return momMenQuestion($id)['title'];"
    paid=once(paid,a,a+'\n'+a.replace('momMen','momFamily'),'TITLE')
    paid=once(paid,'(?:love|men)-','(?:love|men|family)-','PARSE')
    a=match(paid,r"^    if\(str_starts_with\(\$resource,'moment:men-'\)\)\{\n.*?^    \}",'READY')
    paid=once(paid,a,a+'\n'+a.replace('men-','family-').replace('momMen','momFamily'),'READY_CLONE')
    a="$answer=momMenQuestionId($p['id'])?momMenGenerate($p['self'],$p['other'],$p['date'],$p['id']):momLoveGenerate($p['self'],$p['other'],$p['date'],$p['id'],$title);"
    b="$answer=momFamilyQuestionId($p['id'])?momFamilyGenerate($p['self'],$p['other'],$p['date'],$p['id']):(momMenQuestionId($p['id'])?momMenGenerate($p['self'],$p['other'],$p['date'],$p['id']):momLoveGenerate($p['self'],$p['other'],$p['date'],$p['id'],$title));"
    paid=once(paid,a,b,'GENERATION')
    a="if(momMenQuestionId($input['question_id']??null)){"
    b="if(momFamilyQuestionId($input['question_id']??null)){\n        if(!momFamilyQuestionEnabled($input['question_id']))throw new RuntimeException('REAL_MATERIAL_NOT_READY');\n    }elseif(momMenQuestionId($input['question_id']??null)){"
    paid=once(paid,a,b,'BUY')
    new[base+'moment-love-paid.php']=paid.encode()
    for name,var in [('store.php',"$quote['resource_id']"),('fulfillment.php','$resource')]:
        a=f"str_starts_with({var},'moment:men-')"
        new[base+name]=once(old[base+name].decode(),a,a+'||'+a.replace('men-','family-'),name).encode()
    owner=old[web+'owner-ai.php'].decode()
    a=match(owner,r"^    if\(\(\$q\['category'\]\?\?null\)==='men'&&\(\$q\['mode'\]\?\?null\)==='partner'\)\{\n.*?^    \}",'OWNER')
    assert 'momMenGenerate(' in a and 'moment-men25.php' in a and 'omReply(200' in a
    b=a.replace("==='men'","==='family'").replace('moment-men25.php','moment-family25.php').replace('momMenGenerate(','momFamilyGenerate(')
    owner=once(owner,a,a+'\n'+b,'OWNER_CLONE')
    new[web+'owner-ai.php']=owner.encode()
    status=old[web+'sales-status.php'].decode()
    a="'men_ids'=>(naRealWalletGate(naRealWalletConfig())?momMenSaleIds():[])"
    status=once(status,a,a+",'family_ids'=>(naRealWalletGate(naRealWalletConfig())?momFamilySaleIds():[])",'STATUS')
    new[web+'sales-status.php']=status.encode()
    js=old[web+'moment.js'].decode()
    for a,b,label in [
       ('let menSaleIds=new Set();','let menSaleIds=new Set();\n  let familySaleIds=new Set();','STATE'),
       ("(group.dataset.category==='men'&&menSaleIds.size>0)","(group.dataset.category==='men'&&menSaleIds.size>0)||(group.dataset.category==='family'&&familySaleIds.size>0)",'AVAILABLE'),
       ("group.dataset.category==='men'?menSaleIds.size:available?25:0","group.dataset.category==='men'?menSaleIds.size:group.dataset.category==='family'?familySaleIds.size:available?25:0",'COUNT'),
       ("menSaleIds=new Set(status?.ok===true&&Array.isArray(status.men_ids)?status.men_ids:[]);","menSaleIds=new Set(status?.ok===true&&Array.isArray(status.men_ids)?status.men_ids:[]);\n      familySaleIds=new Set(status?.ok===true&&Array.isArray(status.family_ids)?status.family_ids:[]);",'STATUS_READ'),
       ("      menSaleIds=new Set();","      menSaleIds=new Set();\n      familySaleIds=new Set();",'STATUS_RESET'),
       ("q.category==='men'&&!ownerMode&&!menSaleIds.has(q.id)","(q.category==='men'&&!ownerMode&&!menSaleIds.has(q.id))||(q.category==='family'&&!ownerMode&&!familySaleIds.has(q.id))",'CLOSED'),
       ("(q.category==='men'&&(ownerMode||menSaleIds.has(q.id)))","(q.category==='men'&&(ownerMode||menSaleIds.has(q.id)))||(q.category==='family'&&(ownerMode||familySaleIds.has(q.id)))",'OPEN'),
       ("async function toggleLoveAnswer(q,item,body,trigger){","async function toggleLoveAnswer(q,item,body,trigger,selectedDate=null){",'DATE_PARAM')
    ]:js=once(js,a,b,label)
    js=js.replace("['love','money','self','future','men'].includes(","['love','money','self','future','men','family'].includes(")
    a="    const moment=localQuestionMoment();"
    b="""    if(q.id==='family-009'&&!selectedDate){
      const label=elem('label','moment-date-label','Дата свадьбы');
      const field=elem('input','moment-date-input');
      field.type='date';field.min=localQuestionMoment().slice(0,10);field.max='2099-12-31';
      field.value=field.min;label.append(field);
      const next=elem('button','moment-answer-retry','Продолжить');next.type='button';
      next.addEventListener('click',()=>{
        if(!field.value||!field.checkValidity()){field.reportValidity();return;}
        if(!body.isConnected||openLoveId!==q.id)return;
        openLoveId=null;
        toggleLoveAnswer(q,item,body,trigger,field.value);
      });
      body.append(label,next);return;
    }
    const moment=selectedDate?selectedDate+'T12:00':localQuestionMoment();"""
    js=once(js,a,b,'WEDDING_DATE')
    assert 'question_date:moment.slice(0,10)' in js and 'moment:moment' in js,'DATE_PASS'
    new[web+'moment.js']=js.encode()
    html,n=re.subn(r'(src="\./moment\.js\?v=)[^"]+(")',r'\g<1>family25-20261216\2',old[web+'index.html'].decode())
    assert n==1,'CACHE'
    new[web+'index.html']=html.encode()
    save=old[web+'owner-save.php'].decode()
    assert 'naTestOwner($account)' in save
    if "&&in_array(($item['category']??null),['love','men'],true)" in save:
        save=once(save,"&&in_array(($item['category']??null),['love','men'],true)","&&in_array(($item['category']??null),['love','men','family'],true)",'SAVE')
        new[web+'owner-save.php']=save.encode()
    else:
        assert "if(($item['id']??null)===$id){$q=$item;break;}" in save,'SAVE_CATALOG'
    assert 'momPaidParse(' in old[web+'paid-save.php'].decode()
    new[base+'moment-family25.php']=gen
    with tempfile.TemporaryDirectory() as td:
        root=pathlib.Path(td)
        for name in ['moment-love001.php','intimacy-live.php']:
            (root/name).write_bytes(read(base+name))
        (root/'moment-family25-test.php').write_bytes(fixture)
        for p,data in new.items():
            n=p.rsplit('/',1)[1];(root/n).write_bytes(data)
            if n.endswith('.php'):subprocess.run(['php','-l',str(root/n)],check=True)
            if n.endswith('.js'):subprocess.run(['node','--check',str(root/n)],check=True)
        subprocess.run(['php',str(root/'moment-family25-test.php')],check=True)
    print('FAMILY_PREVIEW_PREFLIGHT_OK',len(new),flush=True)
    stamp=os.environ['GITHUB_RUN_ID']+'-'+os.environ.get('GITHUB_RUN_ATTEMPT','1')
    backup=home+'/private/numi-family25-backup-'+stamp;f.mkd(backup)
    for p in new:
        if old[p] is not None:put(backup+'/'+p.rsplit('/',1)[1]+'.bak',old[p])
    marker=base+'moment-family-sales-enabled.json'
    activation=(json.dumps([q['id'] for q in rows])+'\n').encode()
    marker_tmp=marker+'.family-stage-'+stamp
    staged={};promoted=[];activated=False
    try:
        for p,data in new.items():
            staged[p]=p+'.family-stage-'+stamp;put(staged[p],data)
        for p in new:assert opt(p)==old[p],'CONCURRENT_EDIT '+p.rsplit('/',1)[1]
        assert opt(base+'moment-family-sales-enabled.json') is None
        order=[base+'moment-family25.php']+[p for p in new if p!=base+'moment-family25.php']
        for p in order:
            assert opt(p)==old[p],'CONCURRENT_EDIT '+p.rsplit('/',1)[1]
            f.rename(staged[p],p);promoted.append(p);assert read(p)==new[p],'PROMOTE_READBACK'
        after=json.loads(http('sales-status.php'))
        assert after==dict(original_status,family_ids=[]),'UNEXPECTED_PUBLIC_STATUS_CHANGE'
        assert http('moment.js')==new[web+'moment.js'] and http('index.html')==new[web+'index.html'],'HTTPS_MISMATCH'
        guest=json.loads(http('owner-ai.php',403))
        assert guest.get('ok') is False and guest.get('error')=='OWNER_LOGIN_REQUIRED','OWNER_GATE'
        assert opt(base+'moment-family-sales-enabled.json') is None
        put(marker_tmp,activation)
        assert opt(marker) is None,'ACTIVATION_CONFLICT'
        f.rename(marker_tmp,marker);activated=True
        assert read(marker)==activation,'ACTIVATION_READBACK'
        live=json.loads(http('sales-status.php'))
        assert live==dict(original_status,family_ids=[q['id'] for q in rows]),'PUBLIC_ACTIVATION_MISMATCH'
        print('FAMILY_ALL_25_PUBLIC_OK',flush=True)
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
