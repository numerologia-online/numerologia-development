<?php
declare(strict_types=1);
require_once __DIR__.'/wallet-real-payment.php';

/** Durable, account-scoped consultation state. No browser history is authoritative. */
function arielSchema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS numi_ariel_consultations (
      account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      consultation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      state_json MEDIUMTEXT NOT NULL,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(account_id,consultation_id), KEY ix_ariel_recent(account_id,updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS numi_ariel_free_claims (
      account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
      consultation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      claimed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function arielPlan(PDO $db,string $accountId): string {
    $q=$db->prepare("SELECT o.amount_kopeks FROM numi_entitlements e
      JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
      WHERE e.account_id=? AND e.product_code='club_month' AND e.resource_id='club'
      AND e.status='active' AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP())
      AND o.status='paid' AND o.verified_at IS NOT NULL AND o.currency='RUB'
      AND o.provider IN ('real_wallet','real_subscription','referral_bonus')
      ORDER BY o.verified_at DESC,o.id DESC LIMIT 1");
    $q->execute([$accountId]);$amount=$q->fetchColumn();
    if($amount!==false)return match((int)$amount){100=>'day',49000=>'month',99000=>'max',default=>'gift'};
    return naGiftClubExpiry($db,$accountId)!==null?'gift':'none';
}
function arielPrice(string $plan): int {return $plan==='max'?2900:($plan==='none'?10000:4900);}
function arielFreeUsed(PDO $db,string $accountId): bool {
    $q=$db->prepare('SELECT 1 FROM numi_ariel_free_claims WHERE account_id=?');$q->execute([$accountId]);return (bool)$q->fetchColumn();
}
function arielState(PDO $db,string $accountId,string $cid): array {
    $q=$db->prepare('SELECT state_json FROM numi_ariel_consultations WHERE account_id=? AND consultation_id=?');$q->execute([$accountId,$cid]);
    $raw=$q->fetchColumn();return $raw===false?['step'=>0,'mode'=>'normal','cleared'=>false,'cleared_hash'=>'','pending_hash'=>'','turns'=>[]]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
}
function arielSave(PDO $db,string $accountId,string $cid,array $state): void {
    $json=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if(strlen($json)>100000)throw new RuntimeException('ARIEL_STATE_LIMIT');
    $q=$db->prepare('INSERT INTO numi_ariel_consultations(account_id,consultation_id,state_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE state_json=VALUES(state_json)');
    $q->execute([$accountId,$cid,$json]);
}
function arielHistory(PDO $db,string $accountId): array {
    $q=$db->prepare('SELECT consultation_id,state_json FROM numi_ariel_consultations WHERE account_id=? ORDER BY updated_at DESC LIMIT 20');$q->execute([$accountId]);
    $rows=[];foreach($q->fetchAll() as $row){$s=json_decode($row['state_json'],true,32,JSON_THROW_ON_ERROR);$rows[]=['id'=>$row['consultation_id'],'step'=>(int)($s['step']??0),'turns'=>$s['turns']??[],'context'=>$s['context']??null];}
    return $rows;
}
function arielResource(string $cid,int $step): string {return 'ariel:'.$cid.':'.$step;}
function arielReady(PDO $db,string $accountId,string $resource): bool {
    if(!preg_match('/\Aariel:([a-f0-9]{32}):(10|[1-9])\z/D',$resource,$m))return false;
    $s=arielState($db,$accountId,$m[1]);
    return (int)($s['step']??0)===(int)$m[2]-1 && ($s['prepared']['resource']??'')===$resource
      && is_string($s['prepared']['answer']??null) && mb_strlen($s['prepared']['answer'])>=30;
}
/** Only this endpoint can set the internal context. Generic checkout cannot sell this product. */
function arielPurchase(PDO $db,array $account,string $cid,int $step,int $expected,int $bonus): array {
    $accountId=(string)$account['id'];$resource=arielResource($cid,$step);
    if(!arielReady($db,$accountId,$resource))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $already=naRealWalletHasAccess($db,$account,'ariel_question',$resource);
    if($already){
        $q=$db->prepare("SELECT e.id FROM numi_entitlements e JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
          WHERE e.account_id=? AND e.product_code='ariel_question' AND e.resource_id=? AND e.status='active'
          AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP()) AND o.status='paid' AND o.verified_at IS NOT NULL
          AND o.provider IN ('real_wallet','referral_bonus') LIMIT 1");
        $q->execute([$accountId,$resource]);$entitlement=$q->fetchColumn();
        if(!$entitlement)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        return ['already_purchased'=>true,'entitlement_id'=>$entitlement,'balance_kopeks'=>naRealWalletBalance($db,$accountId)];
    }
    $plan=arielPlan($db,$accountId);$price=arielPrice($plan);
    if(!$already&&$expected!==$price)throw new RuntimeException('REAL_PRICE_CHANGED');
    if(!$already&&($bonus<0||$bonus>$price||($bonus>0&&!in_array($plan,['month','max'],true))))throw new RuntimeException('REAL_PRICE_CHANGED');
    if(!$already&&($bonus>nrAvailable($db,$accountId)||$price-$bonus>naRealWalletBalance($db,$accountId)))throw new RuntimeException('REAL_INSUFFICIENT_BALANCE');
    $GLOBALS['numi_ariel_internal']=['account'=>$accountId,'db'=>$db,'expected'=>$expected];
    try{
        $input=['product_code'=>'ariel_question','consultation_id'=>$cid,'ariel_step'=>$step,'use_bonus'=>$bonus>0,'expected_bonus_kopeks'=>$bonus];
        return naRealWalletBuy($db,$account,naRealWalletConfig(),$input,'ariel-'.$cid.'-'.$step,
          static fn(array $item):bool=>($item['product_code']??'')==='ariel_question'&&arielReady($db,$accountId,(string)$item['resource_id']),$expected);
    }finally{unset($GLOBALS['numi_ariel_internal']);}
}
