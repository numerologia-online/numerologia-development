<?php
declare(strict_types=1);
// Staged policy only. Wire to the live account/wallet and persistent consultation service before enabling.
function arielLaunchPrice(DateTimeImmutable $now): int {
    $local=$now->setTimezone(new DateTimeZone('Europe/Moscow'));
    return $local->format('Y-m-d')<'2027-01-01'?2500:4900;
}
function arielLaunchAccess(bool $authenticated,bool $owner,bool $premium,bool $freeUsed,int $step,DateTimeImmutable $now): array {
    if($step<0||$step>10)throw new InvalidArgumentException('INVALID_CONSULTATION_STEP');
    if($step===10)return ['allowed'=>false,'reason'=>'CONSULTATION_COMPLETE','kopeks'=>0];
    if(!$authenticated)return ['allowed'=>false,'reason'=>'LOGIN_REQUIRED','kopeks'=>0];
    if($owner)return ['allowed'=>true,'reason'=>'OWNER_TEST','kopeks'=>0];
    if(!$freeUsed&&$step===0)return ['allowed'=>true,'reason'=>'FIRST_FREE','kopeks'=>0];
    if(!$premium)return ['allowed'=>false,'reason'=>'PREMIUM_REQUIRED','kopeks'=>0];
    return ['allowed'=>true,'reason'=>'PAID_ANSWER','kopeks'=>arielLaunchPrice($now)];
}
