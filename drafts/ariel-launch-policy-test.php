<?php
declare(strict_types=1);
require __DIR__.'/ariel-launch-policy.php';
function eq($a,$b): void {if($a!==$b)throw new RuntimeException('ASSERTION_FAILED: '.json_encode([$a,$b]));}
function fails(callable $fn,string $message): void {
    try{$fn();}catch(Throwable $e){eq($e->getMessage(),$message);return;}
    throw new RuntimeException('EXPECTED_FAILURE: '.$message);
}
foreach(['none'=>10000,'day'=>4900,'month'=>4900,'gift'=>4900,'max'=>2900] as $plan=>$price){
    eq(arielLaunchPrice($plan),$price);
    eq(arielLaunchAccess(true,false,$plan,true,1)['kopeks'],$price);
    foreach([false,true] as $used)for($step=0;$step<10;$step++){
        $access=arielLaunchAccess(true,false,$plan,$used,$step);
        eq($access['reason'],'PAID_ANSWER');
        eq($access['kopeks'],$price);
    }
    eq(arielLaunchAccess(true,false,$plan,true,0)['reason'],'PAID_ANSWER');
    eq(arielLaunchAccess(true,false,$plan,true,10)['reason'],'CONSULTATION_COMPLETE');
    eq(arielLaunchAccess(true,false,$plan,true,1)['bonus_allowed'],in_array($plan,['month','max'],true));
    eq(arielPaymentSplit($plan,$price,0,200000,$price)['cash_kopeks'],$price);
    if(!in_array($plan,['month','max'],true))fails(fn()=>arielPaymentSplit($plan,$price,1,200000,$price),'ARIEL_BONUS_MONTHLY_CLUB_ONLY');
}
eq(arielLaunchAccess(false,false,'none',false,0)['reason'],'LOGIN_REQUIRED');
eq(arielLaunchAccess(true,true,'none',true,9)['kopeks'],0);
eq(arielPaymentSplit('month',4900,4900,49000,0),['gross_kopeks'=>4900,'cash_kopeks'=>0,'bonus_kopeks'=>4900]);
eq(arielPaymentSplit('month',4900,1900,1900,3000)['cash_kopeks'],3000);
fails(fn()=>arielPaymentSplit('month',4900,4900,4899,0),'REAL_PRICE_CHANGED');
eq(arielPaymentSplit('max',2900,2900,200000,0),['gross_kopeks'=>2900,'cash_kopeks'=>0,'bonus_kopeks'=>2900]);
eq(arielPaymentSplit('max',2900,1900,1900,1000)['cash_kopeks'],1000);
fails(fn()=>arielPaymentSplit('max',2500,0,0,2500),'REAL_PRICE_CHANGED');
fails(fn()=>arielPaymentSplit('month',2900,2900,2900,0),'REAL_PRICE_CHANGED');
fails(fn()=>arielPaymentSplit('max',2900,2900,2899,0),'REAL_PRICE_CHANGED');
fails(fn()=>arielPaymentSplit('max',2900,1900,1900,999),'REAL_INSUFFICIENT_BALANCE');
fails(fn()=>arielLaunchPrice('fake'),'INVALID_ARIEL_PLAN');
echo "ARIEL_POLICY_OK\n";
