<?php
declare(strict_types=1);
// Staged policy. Activate only after integration with the live account, wallet and persistent consultation.
const ARIEL_PRICE_PUBLIC = 10000;
const ARIEL_PRICE_CLUB = 4900;
const ARIEL_PRICE_PREMIUM_TEMPORARY = 2900;

function arielLaunchPrice(string $plan): int {
    return match ($plan) {
        'none' => ARIEL_PRICE_PUBLIC,
        'day', 'month', 'gift' => ARIEL_PRICE_CLUB,
        'max' => ARIEL_PRICE_PREMIUM_TEMPORARY,
        default => throw new InvalidArgumentException('INVALID_ARIEL_PLAN'),
    };
}
// Resolve the effective plan on the server, never from a browser claim.
// Use the current active, verified Club order, not the largest historic purchase.
// The caller must run this again under the existing account checkout lock.
function arielVerifiedPlan(PDO $db, string $accountId): string {
    $q=$db->prepare("SELECT o.amount_kopeks FROM numi_entitlements e
        JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
        WHERE e.account_id=? AND e.product_code='club_month' AND e.resource_id='club'
        AND e.status='active' AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP())
        AND o.product_code='club_month' AND o.status='paid' AND o.verified_at IS NOT NULL
        AND o.currency='RUB' AND o.provider IN ('real_wallet','real_subscription','referral_bonus')
        ORDER BY o.verified_at DESC,o.id DESC LIMIT 1");
    $q->execute([$accountId]);
    $price=$q->fetchColumn();
    if($price!==false) {
        return match ((int)$price) {
            100 => 'day', 49000 => 'month', 99000 => 'max',
            default => 'gift',
        };
    }
    return naGiftClubExpiry($db,$accountId)!==null?'gift':'none';
}
function arielLaunchAccess(bool $authenticated,bool $owner,string $plan,bool $freeUsed,int $step): array {
    if($step<0||$step>10)throw new InvalidArgumentException('INVALID_CONSULTATION_STEP');
    $price=arielLaunchPrice($plan);
    $base=['plan'=>$plan,'price_kopeks'=>$price,'bonus_allowed'=>in_array($plan,['month','max'],true),'temporary_price'=>$plan==='max'];
    if($step===10)return $base+['allowed'=>false,'reason'=>'CONSULTATION_COMPLETE','kopeks'=>0];
    if(!$authenticated)return $base+['allowed'=>false,'reason'=>'LOGIN_REQUIRED','kopeks'=>0];
    if($owner)return $base+['allowed'=>true,'reason'=>'OWNER_TEST','kopeks'=>0];
    if(!$freeUsed&&$step===0)return $base+['allowed'=>true,'reason'=>'FIRST_FREE','kopeks'=>0];
    return $base+['allowed'=>true,'reason'=>'PAID_ANSWER','kopeks'=>$price];
}
// Verify the confirmed split; never increase cash silently or spend bonus without consent.
// This check complements the real wallet's transactional balance, bonus and receipt validation.
function arielPaymentSplit(string $plan,int $confirmedPrice,int $confirmedBonus,int $availableBonus,int $cashBalance): array {
    $gross=arielLaunchPrice($plan);
    if($confirmedPrice!==$gross)throw new RuntimeException('REAL_PRICE_CHANGED');
    if($confirmedBonus<0||$confirmedBonus>$gross||$availableBonus<0||$cashBalance<0)throw new InvalidArgumentException('ARIEL_INVALID_SPLIT');
    if($confirmedBonus>0&&!in_array($plan,['month','max'],true))throw new RuntimeException('ARIEL_BONUS_MONTHLY_CLUB_ONLY');
    if($confirmedBonus>$availableBonus)throw new RuntimeException('REAL_PRICE_CHANGED');
    $cash=$gross-$confirmedBonus;
    if($cash>$cashBalance)throw new RuntimeException('REAL_INSUFFICIENT_BALANCE');
    return ['gross_kopeks'=>$gross,'cash_kopeks'=>$cash,'bonus_kopeks'=>$confirmedBonus];
}
