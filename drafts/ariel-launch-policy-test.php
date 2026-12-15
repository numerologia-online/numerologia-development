<?php
declare(strict_types=1);
require __DIR__.'/ariel-launch-policy.php';
function eq($a,$b): void {if($a!==$b)throw new RuntimeException('ASSERTION_FAILED: '.json_encode([$a,$b]));}
$before=new DateTimeImmutable('2026-12-31T20:59:59Z');
$after=new DateTimeImmutable('2026-12-31T21:00:00Z');
eq(arielLaunchPrice($before),2500);
eq(arielLaunchPrice($after),4900);
eq(arielLaunchAccess(false,false,false,false,0,$before)['reason'],'LOGIN_REQUIRED');
eq(arielLaunchAccess(true,false,false,false,0,$before)['reason'],'FIRST_FREE');
eq(arielLaunchAccess(true,false,false,true,0,$before)['reason'],'PREMIUM_REQUIRED');
eq(arielLaunchAccess(true,false,false,true,1,$before)['reason'],'PREMIUM_REQUIRED');
eq(arielLaunchAccess(true,false,true,false,0,$before)['reason'],'FIRST_FREE');
eq(arielLaunchAccess(true,false,true,true,0,$before)['kopeks'],2500);
eq(arielLaunchAccess(true,false,true,true,9,$after)['kopeks'],4900);
eq(arielLaunchAccess(true,false,true,true,10,$after)['reason'],'CONSULTATION_COMPLETE');
eq(arielLaunchAccess(true,true,false,true,9,$after)['kopeks'],0);
echo "ARIEL_POLICY_OK\n";
