<?php
declare(strict_types=1);
// Only local fixtures, never a production database or AI provider.
$dir=$argv[1];
set_exception_handler(static function(Throwable $e):void{
    $message=$e->getMessage();
    // Log only machine-readable test failures and the exception class.
    $code=preg_match('/^[A-Z][A-Z_0-9]{2,100}$/D',$message)?$message:'UNCLASSIFIED';
    if(preg_match('/^Call to undefined function ([A-Za-z_][A-Za-z_0-9]*)\\(\\)/',$message,$m))$code='UNDEFINED_FUNCTION_'.$m[1];
    if(preg_match('/^Class "([A-Za-z_][A-Za-z_0-9]*)" not found/',$message,$m))$code='MISSING_CLASS_'.$m[1];
    if(str_contains($message,'Failed opening required'))$code='MISSING_REQUIRED_FILE';
    if(str_contains($message,'could not find driver'))$code='MISSING_PDO_DRIVER';
    if(str_contains($message,'Cannot redeclare'))$code='DUPLICATE_FUNCTION';
    if(str_contains($message,'SQLSTATE'))$code='FIXTURE_SQL_ERROR';
    echo 'FIXTURE_ERROR: '.get_class($e).' '.$code.' in '.basename($e->getFile()).':'.$e->getLine()."\n";
    exit(1);
});
require_once $dir.'/core.php';
require_once $dir.'/wallet-real.php';
require_once $dir.'/moment-love-paid.php';
require_once $dir.'/fulfillment.php';
function moneyCheck(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
function moneyReject(callable $fn,string $expected):void {
    try{$fn();}catch(Throwable $e){
        $actual=$e->getMessage();
        $safe=preg_match('/^[A-Z][A-Z_0-9]{2,100}$/D',$actual)?$actual:get_class($e);
        moneyCheck(str_contains($actual,$expected),'EXPECTED_'.$expected.'_GOT_'.$safe);
        return;
    }
    throw new RuntimeException('EXPECTED_REJECTION_MISSING');
}
$dsn='mysql:host=127.0.0.1;port=3306;dbname=numi_money_fixture;charset=utf8mb4';
$db=new PDO($dsn,'root','test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
moneyCheck($db->query('SELECT DATABASE()')->fetchColumn()==='numi_money_fixture','FIXTURE_DB_REQUIRED');
$db->exec("CREATE TABLE numi_accounts(id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,email VARCHAR(191) NULL,email_verified_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE numi_orders(id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,product_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,resource_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,amount_kopeks INT UNSIGNED NOT NULL,currency CHAR(3) NOT NULL DEFAULT 'RUB',provider VARCHAR(50) NULL,provider_payment_id VARCHAR(191) NULL,status ENUM('pending','paid','refunded','cancelled') NOT NULL DEFAULT 'pending',verified_at DATETIME NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_entitlements(id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,product_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,resource_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,status ENUM('active','revoked') NOT NULL DEFAULT 'active',expires_at DATETIME NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$a='00000000-0000-4000-8000-000000000101';$b='00000000-0000-4000-8000-000000000102';
foreach([$a,$b] as $i=>$id)$db->prepare('INSERT INTO numi_accounts(id,email,email_verified_at) VALUES(?,?,UTC_TIMESTAMP())')->execute([$id,'fixture'.$i.'@example.test']);
$acc=['id'=>$a];$foreign=['id'=>$b];
naSubscriptionSchema($db);naWalletSchema($db);naRealWalletSchema($db);
$config=['wallet_mode'=>'live','real_wallet_enabled'=>true,'fiscalization_verified'=>true,'refunds_verified'=>true,'advance_offset_receipts_verified'=>true,'offset_receipt_worker_verified'=>true,'launch_approved'=>true,'provider_test_mode'=>false,'shop_id'=>'1234567','secret_key'=>'live_ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'];
$top=naRealWalletTopupIntent($db,$acc,$config,1000,'money-fixture-credit-0001','fixture@example.test');
$q=$db->prepare('SELECT * FROM numi_real_wallet_topups WHERE id=?');$q->execute([$top['topup_id']]);$row=$q->fetch();
$pay=['id'=>'fixture-payment-money001','test'=>false,'status'=>'succeeded','paid'=>true,'amount'=>['value'=>'1000.00','currency'=>'RUB'],'recipient'=>['account_id'=>'1234567'],'metadata'=>['numi_real_wallet_topup'=>$top['topup_id']],'refunded_amount'=>['value'=>'0.00'],'receipt_registration'=>'succeeded'];
naRealWalletAttachVerifiedProvider($db,$row,$pay,$config);
$q->execute([$top['topup_id']]);$row=$q->fetch();
moneyCheck(naRealWalletApplyVerifiedPayment($db,$row,$pay,$config)==='credited','FIXTURE_CREDIT_FAILED');
$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
$future=(new DateTimeImmutable($today))->modify('+1 month')->format('Y-m-d');
$input=['product_code'=>'moment_question','question_id'=>'money-001','birth_date'=>'1990-04-15','question_date'=>$future];
$resource='moment:money-001:1990-04-15:'.$future;
$regular=naCatalogResolve($input,false);$club=naCatalogResolve($input,true);
moneyCheck($regular['price_kopeks']===10000&&$club['price_kopeks']===4900,'WRONG_PRICE');
moneyCheck($regular['resource_id']===$resource&&$regular['availability']==='NOT_LAUNCHED'&&!momPaidReady($regular),'FLAG_NOT_CLOSED');
moneyCheck(momPaidParse('moment:money-002:1990-04-15:'.$future)===null,'UNAPPROVED_QUESTION');
moneyCheck(momPaidParse('moment:money-001:1990-02-31:'.$future)===null,'INVALID_DATE_ACCEPTED');
moneyReject(fn()=>naCatalogResolve(array_replace($input,['question_id'=>'money-002']),false),'INVALID_QUESTION_SUBJECT');
$marker=$dir.'/moment-money001-sales-enabled';
file_put_contents($marker,'money001-v1');
$quote=naRealWalletQuote($db,$acc,$input,'momPaidReady');
moneyCheck($quote['ready']&&$quote['price_kopeks']===10000,'QUOTE_NOT_READY');
$cart=naCartResolve([$input],true,static fn()=>false,[], 'momPaidReady');
moneyCheck($cart['fulfillment_ready']&&$cart['total_kopeks']===4900,'CART_NOT_READY');
$love=['product_code'=>'moment_question','question_id'=>'love-001','birth_date'=>'1990-04-15','other_date'=>'1991-04-15','question_date'=>$today];
moneyCheck(count(momPaidQuestions())===25&&naRealWalletQuote($db,$acc,$love,'momPaidReady')['ready'],'LOVE_REGRESSION');
$balance=naRealWalletBalance($db,$a);$called=0;
moneyCheck(naRealWalletBalance($db,$b)===0,'FOREIGN_WALLET_NOT_EMPTY');
moneyReject(fn()=>momPaidPurchase($db,$acc,$config,$input,'money-fixture-failure-001',10000,static function()use(&$called){$called++;throw new RuntimeException('FIXTURE_FAILURE');}),'REAL_MATERIAL_NOT_READY');
moneyCheck(naRealWalletBalance($db,$a)===$balance&&momPaidRead($resource)===null,'FAILURE_DEBITED_OR_CACHED');
moneyReject(fn()=>momPaidPurchase($db,$foreign,$config,$input,'money-fixture-empty-0001',10000,static fn()=>throw new LogicException('MUST_NOT_GENERATE')),'REAL_INSUFFICIENT_BALANCE');
$answer=str_repeat('Тестовый ответ. ',35);
$first=momPaidPurchase($db,$acc,$config,$input,'money-fixture-buy-0001',10000,static fn()=>$answer);
moneyCheck($first['price_kopeks']===10000&&$first['balance_kopeks']===$balance-10000,'WRONG_REGULAR_DEBIT');
foreach(['money-fixture-buy-0001','money-fixture-buy-0002'] as $key){
    $again=momPaidPurchase($db,$acc,$config,$input,$key,10000,static fn()=>throw new LogicException('DUPLICATE_GENERATION'));
    moneyCheck($again['already_purchased']&&$again['entitlement_id']===$first['entitlement_id']&&$again['balance_kopeks']===$first['balance_kopeks'],'DUPLICATE_DEBIT');
}
$doc=naMaterialBuild('moment_question',$resource);
moneyCheck($doc===$first['material'],'MATERIAL_NOT_READABLE');
moneyCheck(naMaterialEntitlement($db,$foreign,$first['entitlement_id'])===null,'FOREIGN_ACCESS');
moneyCheck(naMaterialEntitlement($db,$acc,$first['entitlement_id'])!==null,'OWN_ACCESS_MISSING');
naRealWalletBuy($db,$acc,$config,['product_code'=>'club_month'],'money-fixture-club-0001',static fn()=>true);
$other=array_replace($input,['question_date'=>(new DateTimeImmutable($future))->modify('+1 month')->format('Y-m-d')]);
$quote=naRealWalletQuote($db,$acc,$other,'momPaidReady');
moneyCheck($quote['ready']&&$quote['club_active']&&$quote['price_kopeks']===4900,'CLUB_PRICE_WRONG');
$balance=naRealWalletBalance($db,$a);
$second=momPaidPurchase($db,$acc,$config,$other,'money-fixture-club-buy-01',4900,static fn()=>$answer);
moneyCheck($second['price_kopeks']===4900&&$second['balance_kopeks']===$balance-4900,'WRONG_CLUB_DEBIT');
$order=$db->prepare("SELECT amount_kopeks FROM numi_orders WHERE account_id=? AND product_code='moment_question' ORDER BY amount_kopeks");$order->execute([$a]);
moneyCheck(array_map('intval',$order->fetchAll(PDO::FETCH_COLUMN))===[4900,10000],'WRONG_ORDER_AMOUNTS');
naRealWalletInvariant($db,$a);
unlink($marker);
moneyCheck(!momPaidReady(naCatalogResolve($input,false)),'FLAG_NOT_CLOSED_AGAIN');
moneyCheck(naMaterialBuild('moment_question',$resource)===$doc,'PAID_MATERIAL_LOST');
echo "PRICE_100_49_AND_DEBITS_OK\nGENERATION_FAILURE_NO_DEBIT\nREOPEN_AND_FOREIGN_ACCESS_OK\nLOVE25_READY\nNO_REAL_PAYMENT_OR_MODEL_CALLS\n";
