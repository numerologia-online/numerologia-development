<?php
declare(strict_types=1);
// Server integration adapter; no new endpoint, credentials, or payment behavior.
require_once __DIR__.'/future25-calculation.php';

function nf25ExistingPeriod(string $birth,string $date,string $kind): array {
    $period=momLovePeriod($birth,$date);
    $py=$period['личный_год'];$pm=$period['личный_месяц'];
    $file='data/year/'.((int)substr($date,0,4)%2?'odd/':'').'energy-'.$py.'.txt';
    $bank=naYearParse(naMaterialRead($file));
    $reading=$kind==='year'?($bank['Год']['Описание']??null):($bank['Связка '.$py.'-'.$pm]['Основной текст']??null);
    return ['number'=>$kind==='year'?$py:$pm,'text'=>$reading];
}

function nf25CloudProvider(array $messages): string {
    return niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
}

function nf25Generate(array $spec,string $id,string $birth,string $asOf,
    callable $readDailyBank,string $approvedPrompt,string $supplement,
    ?callable $provider=null): string {
    $payload=nf25Payload($spec,$id,$birth,$asOf,naMatrix($birth),'nf25ExistingPeriod',$readDailyBank);
    $messages=nf25Messages($payload,$approvedPrompt,$supplement);
    // The existing private Cloud.ru caller is provided by the host, not duplicated.
    $answer=($provider??'nf25CloudProvider')($messages);
    if(!is_string($answer)||mb_strlen(trim($answer),'UTF-8')<250||mb_strlen($answer,'UTF-8')>3500)
        throw new RuntimeException('FUTURE_ANSWER_INVALID');
    $answer=trim(str_replace(["\r\n","\r"],"\n",$answer));
    $paragraphs=preg_split('/\n\s*\n/u',$answer,-1,PREG_SPLIT_NO_EMPTY);
    if(count($paragraphs)!==2 || str_contains($answer,'—'))
        throw new RuntimeException('FUTURE_ANSWER_FORMAT');
    return $answer;
}
