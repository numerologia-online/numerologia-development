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
// Strip source-file control markers from editor output, preserving actual titles.
function ydCleanText(string $text): string {
    $text=preg_replace('/^[ \\t]*(?:#{1,6}[ \\t]*)?(?:Название|Описание)[ \\t]*:?[ \\t]*\\R?/mu','',$text);
    $text=preg_replace('/^[ \\t]*#{1,6}[ \\t]*(?:Год|Связка[ \\t]+[1-9]-[1-9])[ \\t]*\\R?/mu','',$text);
    $text=preg_replace('/^[ \\t]*#{1,6}[ \\t]*/mu','',$text);
    $text=str_replace(['###','##'],'',$text);
    return trim($text);
}
function ydValidate(string $text,string $finish): string {
    $text=ydCleanText($text);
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
    if(is_array($draft)&&is_string($draft['text']??null))$draft['text']=ydCleanText($draft['text']);
    if($method==='GET')ydReply(200,['ok'=>true,'variant'=>$variant,'personal_year'=>$year,'section'=>$section,'source'=>$source,'draft'=>is_array($draft)?$draft:null]);
    $action=(string)($body['action']??'');
    if($action==='generate'){
        $prompt=<<<'PROMPT'
Ты опытный нумеролог и внимательный автор. Перед тобой один конкретный фрагмент существующего годового разбора, выбранный владельцем. Переработай и подробно раскрой именно его. Работай только с переданной авторской трактовкой, не смешивай её с другими годами, месяцами и связками и не меняй расчёты.

НАЗВАНИЯ СОХРАНЯЙ СТРОГО: оставь каждое авторское название и название каждого смыслового раздела выбранного фрагмента без изменений, не сокращай и не придумывай новые названия. Служебные пометки вроде «Название» и «Описание» не являются названиями для читателя. Сохрани все важные мысли, предупреждения и особенности исходного текста. Не придумывай новые нумерологические значения, сроки, числа, события или факты о жизни человека. Если в исходнике говорится о девятилетнем цикле, не превращай его в десятилетие. Примеры должны раскрывать исходный смысл, а не заменять или искажать его.

Напиши живой, глубокий и интересный разбор, который приятно читать и в котором человек может узнать свои мысли, сомнения и ситуации. Вместо общих слов о «пути», «опоре» и «выборе себя» показывай, как это может проявляться в обычной жизни: в работе, деньгах, отношениях или важных решениях, если эти темы относятся к исходной трактовке. Приводи несколько разных конкретных жизненных примеров, объясняй, что человек может почувствовать, какая ошибка возможна и какой шаг поможет. Когда исходная трактовка предупреждает об ошибке или опасности, говори об этом прямо и твёрдо, объясняй на конкретном жизненном примере возможные последствия и что поможет их избежать. Не смягчай предупреждение до общих слов. Рядом с серьёзностью сохраняй добрую поддержку и надежду, без приторности, запугивания и придуманных угроз. Это возможные ситуации, не утверждай, что они обязательно произойдут. Не предполагай наличие супруга, детей, определённой работы или дохода.

ПИШИ КАК ЧЕЛОВЕК. Ты опытный, уверенный, добрый и заботливый нумеролог. Человек должен чувствовать тёплый, душевный разговор с внимательным и заботливым нумерологом, который искренне желает ему добра, умеет утешить, вдохновить и вовремя серьёзно предупредить. Живой красивый литературный русский язык, интересные наблюдения, понятные сравнения, узнаваемые сцены из обычной жизни, подробности чувств, надежд и переживаний. Не говори с читателем командным тоном, не зачитывай инструкцию, не сыпь комплиментами. Не используй канцелярит и штампы вроде внутреннего резонанса, аутентичности, центрированности, потоков, магического отклика мира. Пусть в тексте будет жизнь.

Обращайся на «вы». Пиши нейтрально по отношению к полу читателя: не используй формы мужского или женского рода при обращении и не ставь окончания в скобках вроде «сделал(а)». Перестраивай фразы естественно, чтобы они подходили и женщинам, и мужчинам. Без канцелярита, штампов, высокопарных метафор, повторов и пустого увеличения объёма. Развивай мысль последовательно и подробно, чтобы каждая часть давала читателю что-то новое. ОБЪЁМ С ПРОБЕЛАМИ: если выбран основной текст личного года, ориентируйся на 3000 знаков; если выбрана связка года и месяца, ориентируйся на 11000 знаков. Допустимое отклонение до 10 процентов. Раскрывай содержание через новые конкретные примеры и жизненные ситуации, а не через повторы и пустые фразы.

Формат: живой связный текст крупными содержательными абзацами, без коротких обрывков, списков и Markdown. Для цельного текста ориентируйся на 3–5 крупных абзацев. Сохраняй исходное название и названия имеющихся смысловых разделов без изменений, но не создавай дополнительных подзаголовков. Не используй длинное тире «—» и среднее тире «–» ни в одном месте, перестраивай предложения с помощью точек и запятых. Без формул, технических обозначений связок, упоминаний нейросети и генерации. Не указывай конкретные календарные месяцы или годы, если их нет в исходном фрагменте. Выведи только готовый текст.
PROMPT;
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall([['role'=>'system','content'=>$prompt],['role'=>'user','content'=>json_encode(['раздел'=>$section==='year'?'основной текст личного года':'связка личного года и месяца','авторская_трактовка'=>$source],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]],5000,'google/gemini-3-flash-preview','ydValidate');
        ydReply(200,['ok'=>true,'text'=>$answer,'saved'=>false]);
    }
    if($action==='save'){
        $text=$body['text']??null;
        if(is_string($text))$text=ydCleanText($text);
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
