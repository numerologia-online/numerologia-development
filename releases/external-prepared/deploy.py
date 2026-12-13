import datetime, ftplib, hashlib, io, os, pathlib, ssl, subprocess, urllib.request
PATCH="--- a/account-browser.js\n+++ b/account-browser.js\n@@ -319,8 +319,10 @@\n     pay.textContent=savedInput.checked&&savedMethodVersion&&Number.isInteger(value)&&value>0\n       ? \"Оплатить \"+value.toLocaleString(\"ru-RU\")+\" ₽\" : \"Перейти к оплате\";\n   }\n-  savedInput.addEventListener(\"change\",updateTopupAction);\n-  amountInput.addEventListener(\"input\",updateTopupAction);\n+  savedInput.addEventListener(\"change\",()=>{updateTopupAction();scheduleExternalPayment();});\n+  amountInput.addEventListener(\"input\",()=>{updateTopupAction();scheduleExternalPayment();});\n+  receiptInput.addEventListener(\"input\",scheduleExternalPayment);\n+  methodRadios.forEach(input=>input.addEventListener(\"change\",scheduleExternalPayment));\n   walletForm.append(amountLabel,receiptLabel,methodGroup,savedChoice,pay);\n   const walletLinks=document.createElement(\"div\");walletLinks.className=\"numi-wallet-links\";\n   const ledgerToggle=document.createElement(\"button\");ledgerToggle.type=\"button\";ledgerToggle.className=\"numi-wallet-small\";\n@@ -373,6 +375,7 @@\n     topupCurrentAmount.textContent=walletAmount.textContent;\n     pay.disabled=topupSubmitting||walletMode===null;\n     topupMessage(walletPaymentNotice);\n+    scheduleExternalPayment();\n     dialog.scrollTop=0;\n   }\n   function leaveTopupPage(){\n@@ -422,6 +425,7 @@\n       pending:\"ЮKassa ещё ждёт подтверждения платежа.\"\n     }[status]||\"Не удалось подтвердить статус оплаты.\";\n     if(status===\"credited\")amountInput.value=\"\";\n+    if(status!==\"pending\")preparedTopup=null;\n     walletFeedback.hidden=false;\n     walletFeedback.textContent=walletPaymentNotice;\n     if(!topupPage.hidden)topupMessage(walletPaymentNotice);\n@@ -507,6 +511,61 @@\n     }\n     return {payload,keyName};\n   }\n+  // Prepare an idempotent payment after the customer finishes entering details.\n+  // This lets the actual tap open the existing YooKassa URL in an external browser.\n+  const telegramExternal=Boolean(window.Telegram?.WebApp?.initData&&\n+    typeof window.Telegram.WebApp.openLink===\"function\");\n+  let preparedTopup=null,prepareTimer=null,prepareSequence=0;\n+  function paymentSelection(){\n+    const amount=Number(amountInput.value);\n+    const email=receiptInput.value.trim().toLowerCase();\n+    const method=walletMode===\"live\"?(ownerSmartCheckout?\n+      (savedInput.checked&&savedMethodVersion?\"saved\":\"smart\"):\n+      methodRadios.find(input=>input.checked).value):\"bank_card\";\n+    return {amount,email,method,key:String(current?.id)+\"|\"+amount+\"|\"+email+\"|\"+method};\n+  }\n+  function scheduleExternalPayment(){\n+    if(!telegramExternal||!current||walletMode!==\"live\"||topupPage.hidden)return;\n+    clearTimeout(prepareTimer);\n+    const seq=++prepareSequence, selection=paymentSelection();\n+    if(preparedTopup?.key===selection.key){pay.disabled=false;updateTopupAction();return;}\n+    preparedTopup=null;\n+    if(!Number.isInteger(selection.amount)||selection.amount<1||selection.amount>100000||\n+       !selection.email||!receiptInput.checkValidity()){\n+      pay.disabled=false;updateTopupAction();return;\n+    }\n+    pay.disabled=true;\n+    pay.textContent=\"Готовим оплату…\";\n+    topupMessage(\"Подготавливаем безопасную ссылку на оплату.\");\n+    prepareTimer=setTimeout(async()=>{\n+      const accountId=current.id;\n+      try{\n+        const intent=directIntent(selection.amount,selection.method,selection.email);\n+        const result=await request(\"wallet_topup\",intent.payload);\n+        if(seq!==prepareSequence||current?.id!==accountId)return;\n+        if(!topupIdValid(result.topup_id))throw new Error(\"Не удалось проверить номер пополнения.\");\n+        const record=rememberTopup(accountId,result.topup_id,intent);\n+        let status=result.credited?\"credited\":result.status||\"pending\";\n+        if((result.reused===true&&status===\"pending\")||status===\"succeeded\")\n+          status=(await request(\"wallet_sync\",{topup_id:record.id})).status;\n+        if(seq!==prepareSequence||current?.id!==accountId)return;\n+        if(status!==\"pending\"){\n+          walletTopupNotice(status);\n+          if(status===\"credited\"||status===\"canceled\")clearTopup(accountId,record);\n+          pay.disabled=false;updateTopupAction();\n+          return;\n+        }\n+        preparedTopup={key:selection.key,url:directPaymentUrl(result.confirmation_url),accountId};\n+        pay.disabled=false;updateTopupAction();\n+        topupMessage(\"Ссылка готова. Нажмите «Перейти к оплате».\");\n+      }catch(error){\n+        if(seq===prepareSequence&&current?.id===accountId){\n+          pay.disabled=false;updateTopupAction();\n+          topupMessage(error?.message||\"Не удалось подготовить оплату. Попробуйте ещё раз.\");\n+        }\n+      }\n+    },850);\n+  }\n   walletForm.addEventListener(\"submit\",async event=>{\n     event.preventDefault();\n     if(!current||walletMode===null||topupSubmitting)return;\n@@ -520,6 +579,21 @@\n     if(walletMode===\"live\"&&(!email||!receiptInput.checkValidity())){topupMessage(\"Проверьте адрес почты для чека.\");receiptInput.focus();return;}\n     const accountId=current.id;\n     const method=walletMode===\"live\"?(ownerSmartCheckout?(savedInput.checked&&savedMethodVersion?\"saved\":\"smart\"):methodRadios.find(input=>input.checked).value):\"bank_card\";\n+    if(telegramExternal){\n+      const selection=paymentSelection();\n+      if(preparedTopup?.key!==selection.key||preparedTopup.accountId!==accountId){\n+        topupMessage(\"Подождите, ссылка на оплату ещё готовится.\");\n+        scheduleExternalPayment();\n+        return;\n+      }\n+      try{\n+        window.Telegram.WebApp.openLink(preparedTopup.url);\n+        topupMessage(\"Оплата открыта в браузере. После неё вернитесь сюда.\");\n+      }catch(error){\n+        topupMessage(\"Не удалось открыть браузер. Повторите нажатие.\");\n+      }\n+      return;\n+    }\n     const abort=new AbortController();\n     const timeout=setTimeout(()=>abort.abort(),28000);\n     topupSubmitting=true;\n@@ -821,6 +895,7 @@\n       savedChoice.hidden=!ownerSmartCheckout||!savedMethodVersion;\n       updateTopupAction();\n       pay.disabled=topupSubmitting;\n+      if(telegramExternal)scheduleExternalPayment();\n       methodGroup.hidden=walletMode!==\"live\"||ownerSmartCheckout;\n       receiptLabel.hidden=walletMode!==\"live\";\n       receiptInput.required=walletMode===\"live\";\n"
def blob_sha(data):
    return hashlib.sha1(("blob "+str(len(data))+chr(0)).encode()+data).hexdigest()
with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=40) as ftp:
    ftp.connect("server172.hosting.reg.ru",21)
    ftp.login(os.environ["FTP_USER"],os.environ["FTP_PASSWORD"])
    ftp.prot_p()
    home=ftp.pwd().rstrip("/")
    base=home+"/www/xn--c1adkkdfjbp1a4l.online/"
    js_path,html_path=base+"account-browser.js",base+"index.html"
    def read(p):
        b=io.BytesIO()
        ftp.retrbinary("RETR "+p,b.write)
        return b.getvalue()
    def put(p,data):
        ftp.storbinary("STOR "+p,io.BytesIO(data))
        assert read(p)==data
    old={p:read(p) for p in (js_path,html_path)}
    assert blob_sha(old[js_path])=="ce07ed970015aad48e693b3dc39503fad88c9959","LIVE_JS_CHANGED"
    work=pathlib.Path("/tmp/numi-account-browser.js")
    work.write_bytes(old[js_path])
    subprocess.run(["patch","--silent","--fuzz=0",str(work)],input=PATCH,text=True,check=True)
    js=work.read_bytes()
    assert blob_sha(js)=="1cb2035f0c1d582888892a36731b788179502b2a","PATCH_MISMATCH"
    subprocess.run(["node","--check",str(work)],check=True)
    html=old[html_path].decode()
    before="account-browser.js?v=one-click-checkout-20261213"
    assert html.count(before)==1
    html=html.replace(before,"account-browser.js?v=external-prepared-20261213",1).encode()
    tag="external-prepared-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=home+"/site-safeguard-backups/"+tag
    ftp.mkd(backup)
    for p,data in old.items(): put(backup+"/"+p.rsplit("/",1)[1],data)
    new={js_path:js,html_path:html}
    promoted=[]
    try:
        for p,data in new.items():
            assert read(p)==old[p],"LIVE_CHANGED"
            temp=p+".external-prepared.tmp"
            put(temp,data)
            ftp.rename(temp,p)
            promoted.append(p)
            assert read(p)==data
        domain="нумерология-онлайн.рф".encode("idna").decode()
        with urllib.request.urlopen("https://"+domain+"/account-browser.js?v=external-prepared-20261213",timeout=25) as resp:
            public=resp.read()
        assert blob_sha(public)==blob_sha(js),"PUBLIC_READBACK_MISMATCH"
        print("EXTERNAL_PREPARED_LIVE_OK",tag)
    except Exception:
        for p in reversed(promoted):
            temp=p+".external-prepared.restore.tmp"
            put(temp,old[p])
            ftp.rename(temp,p)
        raise
