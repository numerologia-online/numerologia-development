<?php
declare(strict_types=1);
// Test the production sales module against an isolated MySQL database. The real
// wallet is replaced here; it has its own existing transactional implementation.
function naGiftClubExpiry(PDO $db,string $id): ?string {return null;}
function nrAvailable(PDO $db,string $id): int {return 10000;}
function naRealWalletBalance(PDO $db,string $id): int {return 10000;}
function naRealWalletConfig(): array {return [];}
function naRealWalletHasAccess(PDO $db,array $account,string $code,string $resource): bool {return false;}
function naRealWalletBuy(PDO $db,array $account,array $config,array $input,string $key,callable $ready,?int $price=null): array {
    if(!$ready(['product_code'=>'ariel_question','resource_id'=>arielResource($input['consultation_id'],$input['ariel_step'])]))throw new RuntimeException('READY_GUARD_FAILED');
    return ['charged'=>$price,'bonus'=>$input['expected_bonus_kopeks'],'key'=>$key];
}
$source=file_get_contents(__DIR__.'/../private/ariel-sales.php');
$source=str_replace("require_once __DIR__.'/wallet-real-payment.php';",'',substr($source,5));
eval($source);
function check(bool $value,string $message): void {if(!$value)throw new RuntimeException($message);}
$db=new PDO('mysql:host=127.0.0.1;dbname=ariel_test;charset=utf8mb4','ariel','test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE numi_orders (id VARCHAR(36) PRIMARY KEY,account_id VARCHAR(36),product_code VARCHAR(64),amount_kopeks INT,status VARCHAR(20),verified_at DATETIME,currency CHAR(3),provider VARCHAR(30))");
$db->exec("CREATE TABLE numi_entitlements (account_id VARCHAR(36),order_id VARCHAR(36),product_code VARCHAR(64),resource_id VARCHAR(128),status VARCHAR(20),expires_at DATETIME)");
arielSchema($db);
$a=str_repeat('a',36);$b=str_repeat('b',36);$cid=str_repeat('c',32);
check(arielPlan($db,$a)==='none'&&arielPrice('none')===10000,'public price');
check(arielPrice('day')===4900&&arielPrice('month')===4900&&arielPrice('max')===2900,'plan prices');
check(!arielFreeUsed($db,$a),'first free');
$db->prepare('INSERT INTO numi_ariel_free_claims(account_id,consultation_id) VALUES(?,?)')->execute([$a,$cid]);
check(arielFreeUsed($db,$a)&&!arielFreeUsed($db,$b),'free claim belongs to account');
$resource=arielResource($cid,1);
check(!arielReady($db,$a,$resource),'no purchase before prepared answer');
$state=['step'=>0,'turns'=>[],'prepared'=>['resource'=>$resource,'answer'=>str_repeat('Ответ ',10),'payload_hash'=>'fixed']];
arielSave($db,$a,$cid,$state);
check(arielReady($db,$a,$resource)&&!arielReady($db,$b,$resource),'prepared answer belongs to account');
try{arielPurchase($db,['id'=>$a],$cid,1,4900,0);throw new RuntimeException('missed price change');}catch(RuntimeException $e){check($e->getMessage()==='REAL_PRICE_CHANGED','public price guard');}
$r=arielPurchase($db,['id'=>$a],$cid,1,10000,0);
check($r['charged']===10000&&$r['key']==='ariel-'.$cid.'-1','public purchase');
foreach([100=>'day',49000=>'month',99000=>'max'] as $amount=>$plan){
    $id=str_pad((string)$amount,36,'0',STR_PAD_LEFT);
    $db->prepare("INSERT INTO numi_orders VALUES(?,?, 'club_month',?, 'paid',UTC_TIMESTAMP(),'RUB','real_wallet')")->execute([$id,$a,$amount]);
    $db->prepare("INSERT INTO numi_entitlements VALUES(?,?,'club_month','club','active',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))")->execute([$a,$id]);
    check(arielPlan($db,$a)===$plan,'current plan '.$plan);
    $price=arielPrice($plan);
    if($plan==='day'){
        try{arielPurchase($db,['id'=>$a],$cid,1,$price,100);throw new RuntimeException('day bonus accepted');}
        catch(RuntimeException $e){check($e->getMessage()==='REAL_PRICE_CHANGED','day bonus denied');}
    }else{
        $r=arielPurchase($db,['id'=>$a],$cid,1,$price,100);
        check($r['bonus']===100,'monthly bonus accepted');
    }
    $db->prepare("UPDATE numi_entitlements SET status='inactive' WHERE order_id=?")->execute([$id]);
}
check(arielPlan($db,$a)==='none','expired plans ignored');
echo "Ariel sales integration passed\n";
