<?php
declare(strict_types=1);
/** Send an already-created monthly PDF to its verified Telegram user. */
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_MONTHLY_BOT'] ?? '') !== '1') {
    naReply(403,['ok'=>false,'error'=>'ACCESS']);
}
$origin=(string)($_SERVER['HTTP_ORIGIN']??'');
if ($origin!=='' && !in_array($origin,naAllowedOrigins(),true)) {
    naReply(403,['ok'=>false,'error'=>'ORIGIN_FORBIDDEN']);
}
$path=null;
try {
    $signed=(string)($_SERVER['HTTP_X_TELEGRAM_INIT_DATA']??'');
    if(strlen($signed)<60 || strlen($signed)>4096) naReply(401,['ok'=>false,'error'=>'TELEGRAM']);
    $telegram=naTelegramUser($signed);
    if(!$telegram || empty($telegram['id']) || !preg_match('/\A[0-9]{1,20}\z/',(string)$telegram['id']))
        naReply(401,['ok'=>false,'error'=>'TELEGRAM']);
    $max=10*1024*1024;
    $declared=(int)($_SERVER['CONTENT_LENGTH']??0);
    if($declared>$max)naReply(413,['ok'=>false,'error'=>'SIZE']);
    $data=file_get_contents('php://input',false,null,0,$max+1);
    if(!is_string($data)||strlen($data)<8||strlen($data)>$max||
       ($declared>0&&strlen($data)!==$declared)||substr($data,0,5)!=='%PDF-')
        naReply(400,['ok'=>false,'error'=>'PDF']);
    $path=tempnam(sys_get_temp_dir(),'numi-monthly-pdf-');
    if(!is_string($path)||!chmod($path,0600)||file_put_contents($path,$data,LOCK_EX)!==strlen($data))
        throw new RuntimeException('TEMP_UNAVAILABLE');
    $token=numiBotToken(numiConfig());
    if(!is_string($token)||!preg_match('/\A[0-9]{5,15}:[A-Za-z0-9_-]{30,100}\z/',$token))
        throw new RuntimeException('BOT_CONFIG');
    $request=curl_init('https://api.telegram.org/bot'.$token.'/sendDocument');
    if(!$request)throw new RuntimeException('BOT_INIT');
    curl_setopt_array($request,[
        CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>[
            'chat_id'=>(string)$telegram['id'],
            'document'=>new CURLFile($path,'application/pdf','Личный-разбор-январь-2027.pdf'),
            'caption'=>'Ваш большой разбор месяца в PDF.',
        ],
        CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>60,
    ]);
    $response=curl_exec($request);
    $status=(int)curl_getinfo($request,CURLINFO_HTTP_CODE);
    curl_close($request);
    $result=is_string($response)?json_decode($response,true):null;
    if($status!==200||!is_array($result)||($result['ok']??false)!==true)throw new RuntimeException('BOT_SEND');
    @unlink($path);$path=null;
    naReply(200,['ok'=>true]);
} catch(Throwable $e) {
    if($path!==null)@unlink($path);
    naReply(503,['ok'=>false,'error'=>'DELIVERY']);
}
