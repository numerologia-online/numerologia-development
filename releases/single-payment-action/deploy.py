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
    js=replace(js,'  function showTopupPage(){','  function showTopupPage(){\n    pay.hidden=!paymentLaunch.hidden;')
    js=replace(js,'    paymentLaunch.hidden=true;\n    topupMessage("");','    paymentLaunch.hidden=true;\n    pay.hidden=false;\n    topupMessage("Готовим ссылку на оплату…");')
    js=replace(js,'    if(!Number.isInteger(amount)||amount<1||amount>100000)return;','    if(!Number.isInteger(amount)||amount<1||amount>100000){topupMessage("Введите сумму от 1 до 100 000 ₽.");return;}')
    js=replace(js,'    if(walletMode==="live"&&(!email||!receiptInput.checkValidity()))return;','    if(walletMode==="live"&&(!email||!receiptInput.checkValidity())){topupMessage("Проверьте адрес почты для чека.");receiptInput.focus();return;}')
    js=replace(js,'          paymentLaunch.hidden=false;\n          topupMessage("Открой страницу оплаты. После оплаты вернись сюда — баланс обновится автоматически.");','          paymentLaunch.hidden=false;\n          pay.hidden=true;\n          topupMessage("Ссылка готова. После оплаты вернись сюда — баланс обновится автоматически.");')
    js=replace(js,'    if(status!=="pending")paymentLaunch.hidden=true;','    if(status!=="pending"){paymentLaunch.hidden=true;pay.hidden=false;}')
    html=replace(html,"account-browser.js?v=optional-vpn-tip-20261213","account-browser.js?v=single-payment-action-20261213")
    check=pathlib.Path("/tmp/account-browser-check.js")
    check.write_text(js)
    subprocess.run(["node","--check",str(check)],check=True)
    tag="single-payment-action-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=home+"/site-safeguard-backups/"+tag
    ftp.mkd(backup)
    for p,data in old.items(): put(backup+"/"+p.rsplit("/",1)[1],data)
    new={paths[0]:js.encode(),paths[1]:html.encode()}
    promoted=[]
    try:
        for p,data in new.items():
            assert read(p)==old[p],"LIVE_CHANGED"
            temp=p+".single-action.tmp"
            put(temp,data)
            ftp.rename(temp,p)
            promoted.append(p)
            assert read(p)==data
        domain="нумерология-онлайн.рф".encode("idna").decode()
        with urllib.request.urlopen("https://"+domain+"/account-browser.js?v=single-payment-action-20261213",timeout=25) as resp:
            public=resp.read()
        assert "Ссылка готова. После оплаты".encode() in public
        assert b'pay.hidden=true' in public
        print("SINGLE_PAYMENT_ACTION_LIVE_OK",tag)
    except Exception:
        for p in reversed(promoted):
            temp=p+".single-action.restore.tmp"
            put(temp,old[p])
            ftp.rename(temp,p)
        raise
