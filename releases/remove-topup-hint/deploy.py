import datetime, ftplib, io, os, ssl, subprocess, pathlib, urllib.request

with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=40) as ftp:
    ftp.connect("server172.hosting.reg.ru", 21)
    ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
    ftp.prot_p()
    home=ftp.pwd().rstrip("/")
    base=home+"/www/xn--c1adkkdfjbp1a4l.online/"
    paths=[base+"account-browser.js",base+"index.html"]
    def read(path):
        b=io.BytesIO()
        ftp.retrbinary("RETR "+path,b.write)
        return b.getvalue()
    def put(path,data):
        ftp.storbinary("STOR "+path,io.BytesIO(data))
        assert read(path)==data
    old={p:read(p) for p in paths}
    js=old[paths[0]].decode()
    html=old[paths[1]].decode()
    def replace(src,a,b):
        assert src.count(a)==1,(a[:65],src.count(a))
        return src.replace(a,b,1)
    js=replace(js,'  const paymentHint=document.createElement("aside");paymentHint.className="numi-wallet-payment-hint";\n  paymentHint.hidden=true;\n  paymentHint.textContent="Через СБП вы подтверждаете платёж в приложении банка. Оставьте VPN включённым и после оплаты вернитесь в Telegram.";\n',"")
    js=replace(js,"topupIntro,paymentHint,topupCurrent","topupIntro,topupCurrent")
    js=replace(js,'      paymentHint.hidden=walletMode!=="live"||!telegramCheckout;\n',"")
    js=replace(js,'topupMessage("Открой оплату в браузере и подтверди её в приложении банка. Потом вернись в мини-приложение — баланс проверится автоматически.");','topupMessage("Открой страницу оплаты. После оплаты вернись сюда — баланс обновится автоматически.");')
    html=replace(html,"account-browser.js?v=external-payment-20261213","account-browser.js?v=topup-hint-removed-20261213")
    assert "paymentHint" not in js and 'openLink(paymentLaunch.href)' in js
    check=pathlib.Path("/tmp/account-browser-check.js")
    check.write_text(js)
    subprocess.run(["node","--check",str(check)],check=True)
    tag="remove-topup-hint-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=home+"/site-safeguard-backups/"+tag
    ftp.mkd(backup)
    for p,data in old.items(): put(backup+"/"+p.rsplit("/",1)[1],data)
    new={paths[0]:js.encode(),paths[1]:html.encode()}
    promoted=[]
    try:
        for p,data in new.items():
            assert read(p)==old[p],"LIVE_CHANGED"
            temp=p+".remove-hint.tmp"
            put(temp,data)
            ftp.rename(temp,p)
            promoted.append(p)
            assert read(p)==data
        domain="нумерология-онлайн.рф".encode("idna").decode()
        with urllib.request.urlopen("https://"+domain+"/account-browser.js?v=topup-hint-removed-20261213",timeout=25) as resp:
            public=resp.read()
        assert b'paymentHint' not in public and b'openLink(paymentLaunch.href)' in public
        print("TOPUP_HINT_REMOVED_LIVE_OK",tag)
    except Exception:
        for p in reversed(promoted):
            temp=p+".remove-hint.restore.tmp"
            put(temp,old[p])
            ftp.rename(temp,p)
        raise
