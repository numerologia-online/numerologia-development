import datetime, ftplib, io, os, ssl, subprocess, pathlib, urllib.request
with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=40) as ftp:
    ftp.connect("server172.hosting.reg.ru",21)
    ftp.login(os.environ["FTP_USER"],os.environ["FTP_PASSWORD"])
    ftp.prot_p()
    home=ftp.pwd().rstrip("/")
    base=home+"/www/xn--c1adkkdfjbp1a4l.online/"
    paths=[base+"account-browser.js",base+"index.html"]
    def read(p):
        b=io.BytesIO()
        ftp.retrbinary("RETR "+p,b.write)
        return b.getvalue()
    def put(p,data):
        ftp.storbinary("STOR "+p,io.BytesIO(data))
        assert read(p)==data
    old={p:read(p) for p in paths}
    js=old[paths[0]].decode()
    html=old[paths[1]].decode()
    a='  topupStyle.textContent+="\\n#account-dialog .numi-wallet-payment-hint[hidden]{display:none!important}";'
    assert js.count(a)==1
    js=js.replace(a,a+'\n  topupStyle.textContent+="\\n#account-dialog .numi-wallet-main-button[hidden]{display:none!important}";',1)
    a="account-browser.js?v=single-payment-action-20261213"
    assert html.count(a)==1
    html=html.replace(a,"account-browser.js?v=single-payment-hidden-20261213",1)
    check=pathlib.Path("/tmp/account-browser-check.js")
    check.write_text(js)
    subprocess.run(["node","--check",str(check)],check=True)
    tag="single-payment-hidden-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=home+"/site-safeguard-backups/"+tag
    ftp.mkd(backup)
    for p,data in old.items(): put(backup+"/"+p.rsplit("/",1)[1],data)
    new={paths[0]:js.encode(),paths[1]:html.encode()}
    promoted=[]
    try:
        for p,data in new.items():
            assert read(p)==old[p],"LIVE_CHANGED"
            temp=p+".button-hidden.tmp"
            put(temp,data)
            ftp.rename(temp,p)
            promoted.append(p)
            assert read(p)==data
        domain="нумерология-онлайн.рф".encode("idna").decode()
        with urllib.request.urlopen("https://"+domain+"/account-browser.js?v=single-payment-hidden-20261213",timeout=25) as resp:
            public=resp.read()
        assert b'numi-wallet-main-button[hidden]' in public
        print("SINGLE_PAYMENT_HIDDEN_LIVE_OK",tag)
    except Exception:
        for p in reversed(promoted):
            temp=p+".button-hidden.restore.tmp"
            put(temp,old[p])
            ftp.rename(temp,p)
        raise
