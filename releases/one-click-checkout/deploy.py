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
    def replace(src,a,b):
        assert src.count(a)==1,(a[:65],src.count(a))
        return src.replace(a,b,1)
    js=replace(js,'pay.textContent="Продолжить";pay.disabled=true','pay.textContent="Перейти к оплате";pay.disabled=true')
    js=replace(js,' : "Продолжить";',' : "Перейти к оплате";')
    start=js.index('  const paymentLaunch=document.createElement("a");')
    end=js.index('  topupPage.append(',start)
    js=js[:start]+js[end:]
    js=replace(js,'walletForm,vpnTip,paymentLaunch,topupFeedback','walletForm,vpnTip,topupFeedback')
    js=replace(js,'    pay.hidden=!paymentLaunch.hidden;\n','')
    js=replace(js,'    if(status!=="pending"){paymentLaunch.hidden=true;pay.hidden=false;}\n','')
    js=replace(js,'    paymentLaunch.hidden=true;\n    pay.hidden=false;\n    topupMessage("Готовим ссылку на оплату…");','    topupMessage("Открываем страницу оплаты…");')
    js=replace(js,'        if(window.Telegram?.WebApp?.initData&&typeof window.Telegram.WebApp.openLink==="function"){\n          paymentLaunch.href=paymentUrl;\n          paymentLaunch.hidden=false;\n          pay.hidden=true;\n          topupMessage("Ссылка готова. После оплаты вернись сюда — баланс обновится автоматически.");\n        }else location.assign(paymentUrl);','        location.assign(paymentUrl);')
    assert "paymentLaunch" not in js
    html=replace(html,"account-browser.js?v=single-payment-hidden-20261213","account-browser.js?v=one-click-checkout-20261213")
    check=pathlib.Path("/tmp/account-browser-check.js")
    check.write_text(js)
    subprocess.run(["node","--check",str(check)],check=True)
    tag="one-click-checkout-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=home+"/site-safeguard-backups/"+tag
    ftp.mkd(backup)
    for p,data in old.items(): put(backup+"/"+p.rsplit("/",1)[1],data)
    new={paths[0]:js.encode(),paths[1]:html.encode()}
    promoted=[]
    try:
        for p,data in new.items():
            assert read(p)==old[p],"LIVE_CHANGED"
            temp=p+".one-click.tmp"
            put(temp,data)
            ftp.rename(temp,p)
            promoted.append(p)
            assert read(p)==data
        domain="нумерология-онлайн.рф".encode("idna").decode()
        with urllib.request.urlopen("https://"+domain+"/account-browser.js?v=one-click-checkout-20261213",timeout=25) as resp:
            public=resp.read()
        assert "Перейти к оплате".encode() in public and b"location.assign(paymentUrl)" in public and b"paymentLaunch" not in public
        print("ONE_CLICK_CHECKOUT_LIVE_OK",tag)
    except Exception:
        for p in reversed(promoted):
            temp=p+".one-click.restore.tmp"
            put(temp,old[p])
            ftp.rename(temp,p)
        raise
