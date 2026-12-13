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
    js=replace(js,'  topupIntro.textContent="Введите сумму и выберите способ оплаты.";', '  topupIntro.textContent="Введите сумму и выберите способ оплаты.";\n  const vpnTip=document.createElement("small");\n  vpnTip.className="numi-wallet-vpn-tip";\n  vpnTip.textContent="Если оплата не проходит, попробуйте отключить VPN на странице ЮKassa.";\n  vpnTip.style.cssText="display:block;margin:10px 0 0;color:#6b7b70;font:12px/1.35 system-ui";')
    js=replace(js,"topupCurrent,walletForm,paymentLaunch,topupFeedback)","topupCurrent,walletForm,vpnTip,paymentLaunch,topupFeedback)")
    html=replace(html,"account-browser.js?v=topup-hint-removed-20261213","account-browser.js?v=optional-vpn-tip-20261213")
    assert "paymentHint" not in js and 'openLink(paymentLaunch.href)' in js
    check=pathlib.Path("/tmp/account-browser-check.js")
    check.write_text(js)
    subprocess.run(["node","--check",str(check)],check=True)
    tag="optional-vpn-tip-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=home+"/site-safeguard-backups/"+tag
    ftp.mkd(backup)
    for p,data in old.items(): put(backup+"/"+p.rsplit("/",1)[1],data)
    new={paths[0]:js.encode(),paths[1]:html.encode()}
    promoted=[]
    try:
        for p,data in new.items():
            assert read(p)==old[p],"LIVE_CHANGED"
            temp=p+".vpn-tip.tmp"
            put(temp,data)
            ftp.rename(temp,p)
            promoted.append(p)
            assert read(p)==data
        domain="нумерология-онлайн.рф".encode("idna").decode()
        with urllib.request.urlopen("https://"+domain+"/account-browser.js?v=optional-vpn-tip-20261213",timeout=25) as resp:
            public=resp.read()
        assert "Если оплата не проходит, попробуйте отключить VPN".encode() in public
        assert b'paymentHint' not in public
        print("OPTIONAL_VPN_TIP_LIVE_OK",tag)
    except Exception:
        for p in reversed(promoted):
            temp=p+".vpn-tip.restore.tmp"
            put(temp,old[p])
            ftp.rename(temp,p)
        raise
