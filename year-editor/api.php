<?php
declare(strict_types=1);
// Owner-only editorial drafts. Never read or modify the live report's data.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
function ydReply(int $status,array $payload): never {
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
function ydValidate(string $text,string $finish): string {
    $text=trim($text);
    if($finish!=='stop')throw new RuntimeException('GENERATION_INCOMPLETE');
    if(mb_strlen($text)<500||mb_strlen($text)>16000)throw new RuntimeException('TEXT_LENGTH');
    return $text;
}
function ydSource(string $variant,int $year,string $section): string {
    $path=dirname(__DIR__).'/data/year/'.($variant==='odd'?'odd/':'').'energy-'.$year.'.txt';
    $text=@file_get_contents($path);
    if(!is_string($text)||strlen($text)>1000000)throw new RuntimeException('SOURCE_NOT_FOUND');
    $heading=$section==='year'?'## Год':'## Связка '.$year.'-'.$section;
    if(!preg_match('/^'.preg_quote($heading,'/').'[ \t]*\r?$/mu',$text,$match,PREG_OFFSET_CAPTURE))throw new RuntimeException('SOURCE_NOT_FOUND');
    $start=$match[0][1];
    $offset=$start+strlen($match[0][0]);
    if(preg_match('/^## /m',$text,$next,PREG_OFFSET_CAPTURE,$offset))$block=substr($text,$start,$next[0][1]-$start);
    else $block=substr($text,$start);
    if(mb_strlen(trim($block))<80)throw new RuntimeException('SOURCE_TOO_SHORT');
    return trim($block);
}
function ydStoreRoot(): string {
    $path=dirname(__DIR__,3).'/private/numi-account-20261031/year-editor-drafts';
    if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('DRAFT_DIRECTORY_UNAVAILABLE');
    return $path;
}
try {
    require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
    $account=naCurrent(naDB());
    if(!$account||!naTestOwner($account))ydReply(403,['ok'=>false,'error'=>'OWNER_ONLY']);
    $method=$_SERVER['REQUEST_METHOD']??'';
    if($method==='GET'&&isset($_GET['check']))ydReply(200,['ok'=>true,'owner'=>true]);
    $body=[];
    if($method==='POST'){
        if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))ydReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
        $raw=file_get_contents('php://input',false,null,0,50001);
        if(!is_string($raw)||strlen($raw)>50000)ydReply(400,['ok'=>false,'error'=>'BODY_INVALID']);
        $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($body))ydReply(400,['ok'=>false,'error'=>'BODY_INVALID']);
    }elseif($method!=='GET')ydReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    $variant=(string)($body['variant']??$_GET['variant']??'odd');
    $year=(int)($body['personal_year']??$_GET['personal_year']??1);
    $section=(string)($body['section']??$_GET['section']??'year');
    if(!in_array($variant,['odd','even'],true)||$year<1||$year>9||($section!=='year'&&!preg_match('/^[1-9]$/D',$section)))ydReply(400,['ok'=>false,'error'=>'SELECTION_INVALID']);
    $source=ydSource($variant,$year,$section);
    $path=ydStoreRoot().'/'.$variant.'-'.$year.'-'.$section.'.json';
    $draft=is_file($path)?json_decode((string)file_get_contents($path),true):null;
    if($method==='GET')ydReply(200,['ok'=>true,'variant'=>$variant,'personal_year'=>$year,'section'=>$section,'source'=>$source,'draft'=>is_array($draft)?$draft:null]);
    $action=(string)($body['action']??'');
    if($action==='generate'){
        $prompt=<<<'PROMPT'
Ты опытный и заботливый нумеролог. Подготовь расширенный фрагмент годового разбора для читателя на основе полной авторской трактовки, переданной в данных. Это будущая закрытая редакционная версия, а не новый расчёт.

Сохрани все существенные смыслы, направления и предупреждения исходной трактовки. Не подменяй её общими советами, не противоречь ей и не придумывай факты о жизни человека. Раскрой каждую исходную тему глубже через понятные жизненные ситуации, возможности, решения и их возможные последствия. Где исходная трактовка не содержит конкретного события, не обещай его. Пиши тепло, интересно, по-человечески, без канцелярита, повторов и заискивания. Обращайся на вы. Читатель может иметь любое семейное положение, профессию и пол.

Не показывай формулы, числа и названия расчётных связок. Не используй длинные тире, не добавляй медицинских диагнозов и необоснованно категоричных финансовых решений. Это не прогноз на конкретный календарный месяц, не называй месяцы и годы, если их нет в исходнике. Исходные заголовки и темы можно сохранять и раскрывать подробнее, но не придумывай новых нумерологических значений. Не упоминай модель, промпт и процесс генерации.

Напиши цельный содержательный текст с короткими понятными заголовками и абзацами. Ориентир от 2500 до 6000 знаков, без искусственного повтора ради объёма. Выведи только готовый текст.
PROMPT;
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall([['role'=>'system','content'=>$prompt],['role'=>'user','content'=>json_encode(['раздел'=>$section==='year'?'основной текст личного года':'связка личного года и месяца','авторская_трактовка'=>$source],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]],5000,'google/gemini-3-flash-preview','ydValidate');
        ydReply(200,['ok'=>true,'text'=>$answer,'saved'=>false]);
    }
    if($action==='save'){
        $text=$body['text']??null;
        if(!is_string($text)||mb_strlen(trim($text))<80||mb_strlen($text)>16000)ydReply(400,['ok'=>false,'error'=>'TEXT_LENGTH']);
        $record=['schema_version'=>1,'variant'=>$variant,'personal_year'=>$year,'section'=>$section,'source_sha256'=>hash('sha256',$source),'source'=>$source,'text'=>trim($text),'saved_at'=>gmdate('c'),'status'=>'draft'];
        $json=json_encode($record,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $tmp=tempnam(ydStoreRoot(),'year-');
        if($tmp===false||file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('DRAFT_SAVE_FAILED');
        @chmod($path,0600);
        ydReply(200,['ok'=>true,'saved'=>true,'saved_at'=>$record['saved_at']]);
    }
    ydReply(400,['ok'=>false,'error'=>'ACTION_INVALID']);
}catch(Throwable $e){
    error_log('YEAR_DRAFT_EDITOR:'.get_class($e).':'.$e->getMessage());
    $reason=$e->getMessage();
    $safe=preg_match('/\A[A-Z][A-Z0-9_]{2,80}\z/D',$reason)===1?$reason:'EDITOR_INTERNAL_ERROR';
    ydReply(503,['ok'=>false,'error'=>'EDITOR_UNAVAILABLE','reason'=>$safe]);
}
