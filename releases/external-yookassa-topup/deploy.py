import datetime
import ftplib
import io
import os
import pathlib
import ssl
import subprocess
import urllib.request


def once(source, old, new):
    assert source.count(old) == 1, ("ANCHOR_MISMATCH", old[:70], source.count(old))
    return source.replace(old, new, 1)


with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=40) as ftp:
    ftp.connect("server172.hosting.reg.ru", 21)
    ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
    ftp.prot_p()
    home = ftp.pwd().rstrip("/")
    web = home + "/www/xn--c1adkkdfjbp1a4l.online/"
    js_path, html_path = web + "account-browser.js", web + "index.html"

    def read(path):
        buffer = io.BytesIO()
        ftp.retrbinary("RETR " + path, buffer.write)
        return buffer.getvalue()

    def put(path, data):
        ftp.storbinary("STOR " + path, io.BytesIO(data))
        assert read(path) == data, "FTP_READBACK"

    original = {p: read(p) for p in (js_path, html_path)}
    js = original[js_path].decode("utf-8")
    html = original[html_path].decode("utf-8")
    js = once(js, "  dialog.append(topupStyle);", '''  topupStyle.textContent+="\\n#account-dialog .numi-wallet-external-pay{display:block;box-sizing:border-box;width:100%;margin:12px 0 0;padding:14px 18px;border-radius:14px;background:#1d614b;color:#fff;text-align:center;text-decoration:none;font:700 16px/1.35 system-ui}\\n#account-dialog .numi-wallet-external-pay[hidden]{display:none!important}";
  dialog.append(topupStyle);''')
    js = once(js,
        '  topupPage.append(topupBack,topupTitle,topupIntro,paymentHint,topupCurrent,walletForm,topupFeedback);',
        '''  const paymentLaunch=document.createElement("a");
  paymentLaunch.className="numi-wallet-external-pay";
  paymentLaunch.textContent="Открыть оплату во внешнем браузере";
  paymentLaunch.target="_blank";
  paymentLaunch.rel="noopener noreferrer";
  paymentLaunch.hidden=true;
  paymentLaunch.addEventListener("click",event=>{
    const app=window.Telegram?.WebApp;
    if(app?.initData&&typeof app.openLink==="function"){
      event.preventDefault();
      app.openLink(paymentLaunch.href);
    }
  });
  topupPage.append(topupBack,topupTitle,topupIntro,paymentHint,topupCurrent,walletForm,paymentLaunch,topupFeedback);''')
    js = once(js, '    walletPaymentNotice={', '    if(status!=="pending")paymentLaunch.hidden=true;\n    walletPaymentNotice={')
    js = once(js, '    walletPaymentNotice="";\n    topupMessage("");\n    let refreshBalance=false;',
        '    walletPaymentNotice="";\n    paymentLaunch.hidden=true;\n    topupMessage("");\n    let refreshBalance=false;')
    js = once(js,
        '      if(dialog.open&&!topupPage.hidden)location.assign(directPaymentUrl(result.confirmation_url));',
        '''      if(dialog.open&&!topupPage.hidden){
        const paymentUrl=directPaymentUrl(result.confirmation_url);
        if(window.Telegram?.WebApp?.initData&&typeof window.Telegram.WebApp.openLink==="function"){
          paymentLaunch.href=paymentUrl;
          paymentLaunch.hidden=false;
          topupMessage("Открой оплату в браузере и подтверди её в приложении банка. Потом вернись в мини-приложение — баланс проверится автоматически.");
        }else location.assign(paymentUrl);
      }''')
    html = once(html, 'account-browser.js?v=club-details-20261213',
                'account-browser.js?v=external-payment-20261213')
    assert js.count('Открыть оплату во внешнем браузере') == 1
    assert 'window.addEventListener("focus",()=>{void checkWalletReturn();});' in js
    check = pathlib.Path('/tmp/account-browser-external.js')
    check.write_text(js)
    subprocess.run(['node', '--check', str(check)], check=True)
    updated = {js_path: js.encode(), html_path: html.encode()}
    tag = 'external-payment-' + datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    backup = home + '/site-safeguard-backups/' + tag
    ftp.mkd(backup)
    for path, data in original.items():
        put(backup + '/' + path.rsplit('/', 1)[1], data)
    promoted = []
    try:
        for path, data in updated.items():
            assert read(path) == original[path], 'LIVE_CHANGED'
            temporary = path + '.external-payment.tmp'
            put(temporary, data)
            ftp.rename(temporary, path)
            promoted.append(path)
            assert read(path) == data, 'PROMOTION_READBACK'
        domain = 'нумерология-онлайн.рф'.encode('idna').decode()
        with urllib.request.urlopen('https://' + domain + '/account-browser.js?v=external-payment-20261213', timeout=25) as response:
            public = response.read()
        assert b'numi-wallet-external-pay' in public and b'openLink(paymentLaunch.href)' in public
        print('EXTERNAL_PAYMENT_LIVE_OK', tag, 'JS_SYNTAX_OK', 'PUBLIC_READBACK_OK')
    except Exception:
        for path in reversed(promoted):
            temporary = path + '.external-payment.restore.tmp'
            put(temporary, original[path])
            ftp.rename(temporary, path)
        raise
