<?php
declare(strict_types=1);
// Draft-only, owner-only editorial endpoint. Not connected to customer generation.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
function mmReply(int $status,array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
function mmSplitJournal(string $raw): array {
    $text=trim($raw);
    preg_match_all('/^=== ГЛАВА (10|[1-9]) ===[ \t]*$/mu',$text,$markers,PREG_OFFSET_CAPTURE);
    if(count($markers[0])!==10)throw new RuntimeException('MAGAZINE_CHAPTER_COUNT');
    $chapters=[];
    foreach($markers[0] as $i=>$entry){
        if((int)$markers[1][$i][0]!==$i+1)throw new RuntimeException('MAGAZINE_CHAPTER_ORDER');
        $from=$entry[1]+strlen($entry[0]);
        $to=$i===9?strlen($text):$markers[0][$i+1][1];
        $part=trim(substr($text,$from,$to-$from));
        if(mb_strlen($part)<650||mb_strlen($part)>8500)throw new RuntimeException('MAGAZINE_CHAPTER_LENGTH');
        $chapters[]=$part;
    }
    return $chapters;
}
function mmValidate(string $text,string $finish): string {
    if($finish!=='stop')throw new RuntimeException('MAGAZINE_GENERATION_INCOMPLETE');
    mmSplitJournal($text);
    return trim($text);
}
function mmReduce(int $n): int {
    while($n>9)$n=array_sum(array_map('intval',str_split((string)$n)));
    return $n ?: 9;
}
function mmSource(int $personalYear): array {
    $month=mmReduce($personalYear+1);
    $filename=dirname(__DIR__).'/data/year/odd/energy-'.$personalYear.'.txt';
    $text=@file_get_contents($filename);
    if(!is_string($text))throw new RuntimeException('SOURCE_NOT_FOUND');
    $heading='## Связка '.$personalYear.'-'.$month;
    $start=strpos($text,$heading."\n");
    if($start===false)throw new RuntimeException('SOURCE_LINK_NOT_FOUND');
    $next=strpos($text,"\n## ",$start+strlen($heading));
    $block=substr($text,$start,$next===false?null:$next-$start);
    if(mb_strlen($block)<400)throw new RuntimeException('SOURCE_TOO_SHORT');
    return [$month,$block];
}
function mmStoreRoot(): string {
    $path=dirname(__DIR__,3).'/private/numi-account-20261031/monthly-magazine-drafts';
    if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('DRAFT_DIRECTORY_UNAVAILABLE');
    return $path;
}
function mmPath(int $personalYear): string {
    return mmStoreRoot().'/2027-01-'. $personalYear .'-'.mmReduce($personalYear+1).'.json';
}
$chapters=[
    'Главная история января',
    'Ваши возможности и главный поворот',
    'Деньги и финансовые перспективы',
    'Работа, дело и новые направления',
    'Любовь и близкие отношения',
    'Семья, друзья и окружение',
    'Внутреннее состояние и ресурс',
    'Главный риск и возможные ошибки',
    'Важные решения и ситуации месяца',
    'Главное послание и завершение месяца'
];
try{
    require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
    $db=naDB();
    $account=naCurrent($db);
    if(!$account||!naTestOwner($account))mmReply(403,['ok'=>false,'error'=>'OWNER_ONLY']);
    if(($_SERVER['REQUEST_METHOD']??'')==='GET' && isset($_GET['check']))mmReply(200,['ok'=>true,'owner'=>true]);
    $method=$_SERVER['REQUEST_METHOD']??'';
    $body=[];
    if($method==='POST'){
        if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))mmReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
        $raw=file_get_contents('php://input',false,null,0,150001);
        if(!is_string($raw)||strlen($raw)>150000)mmReply(400,['ok'=>false,'error'=>'BODY_INVALID']);
        $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($body))mmReply(400,['ok'=>false,'error'=>'BODY_INVALID']);
    }
    $personalYear=(int)($body['personal_year']??$_GET['personal_year']??1);
    if($personalYear<1||$personalYear>9)mmReply(400,['ok'=>false,'error'=>'YEAR_RANGE']);
    [$personalMonth,$source]=mmSource($personalYear);
    $path=mmPath($personalYear);
    $draft=is_file($path)?json_decode((string)file_get_contents($path),true):null;
    if(!is_array($draft))$draft=[
        'schema_version'=>1,'product'=>'Большой разбор месяца','calendar_year'=>2027,'calendar_month'=>1,
        'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'status'=>'draft',
        'source'=>'data/year/odd/energy-'.$personalYear.'.txt','chapters'=>[]
    ];
    if($method==='GET')mmReply(200,['ok'=>true,'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'chapter_titles'=>$chapters,'draft'=>$draft]);
    if($method!=='POST')mmReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    $action=(string)($body['action']??'');
    if($action==='generate_all'){
        $prompt=<<<'PROMPT'
Ты уверенный, опытный нумеролог с глубокой, душевной и заботливой манерой разговора, а также редактор большого женского журнала. Пиши с авторитетом нумеролога, но не объясняй читательнице, как ты считаешь, почему получил такие выводы, какие формулы или показатели использовал. Сразу рассказывай о её возможностях, чувствах, жизненных ситуациях и важных решениях. По одной ПОЛНОЙ АВТОРСКОЙ трактовке личного года и личного месяца напиши один целостный подробный разбор месяца из десяти глав. Это именно нумерологический разбор, а не мотивационная литература. Авторские значения, связи, возможности и предостережения главнее красоты речи.

Используй только смысл переданной трактовки, включая основной текст и тематические разделы. Не придумывай другие значения чисел, факты о личной жизни читательницы, неподтверждённые исходной трактовкой события или точные даты. Раскрывай результат через конкретные правильные действия, уверенно показывай, к какому хорошему итогу они ведут, без постоянных сомнений и оговорок. Раскрывай вероятные повседневные сценарии: ситуация могла бы выглядеть так; возможна встреча, разговор, новое предложение, задержка, развилка или решение. Показывай подробные живые примеры и эмоциональные нюансы, но не превращай примеры в обещания. Добавь эмоциональную полярность и яркие контрасты. Если трактовка открывает сильные возможности, раскрывай их смело, с радостью, надеждой, ощущением настоящего шанса и конкретными примерами того, что хорошего может произойти. Если она предупреждает о риске, говори об этом выразительно и серьёзно, показывай возможную цену ошибки, последствия промедления или неверного выбора. Пусть читательница почувствует и вдохновение от перспектив, и важность предупреждений. Не сглаживай все главы до одного спокойного тона, свободно меняй эмоциональную силу по смыслу каждой темы. Не усиливай страх и восторг там, где исходная трактовка их не обосновывает, не обещай неизбежных бед или чудес. Метафоры используй бережно, как способ лучше понять нумерологический смысл. Главная задача каждой главы, помочь читательнице вывести соответствующую сферу жизни в плюс. Будь уверенным, тёплым и душевным нумерологом, который искренне заинтересован в её благополучии. Возможности раскрывай ярко, вдохновляюще, с радостью, надеждой и конкретными привлекательными результатами, объясняй, какие шансы необходимо использовать и какие действия помогут получить лучший результат. Об опасных ошибках предупреждай твёрдо, убедительно, настойчиво и прямо, показывай, к чему приведёт неверный выбор и чего делать категорически нельзя. Показывай силу поступков и решений самой читательницы, не обещая ей неизбежных внешних событий независимо от её действий. Не будь приторно комплиментарным, не успокаивай автоматически, не подменяй прогноз пустыми мотивирующими фразами. Пиши как близкий, мудрый и внимательный собеседник, живо, эмоционально, с заботой, без назидательности и искусственного пафоса. Сохраняй разные сюжеты для каждой главы, раскрывай их через узнаваемые истории, не повторяй одно и то же нравоучение десять раз.

СТРОГО запрещено показывать формулы, способы вычисления, номера энергий, числа личного года и месяца, номер связки, технические названия исходных показателей, шаги расчёта. Нумерологическая основа должна ощущаться в содержании, а не в перечислении цифр. Не упоминай ИИ и генерацию. Не рассказывай о методике, вычислениях, трактовках, источниках, схемах и принципах прогнозирования. Не используй обороты вроде «по моим расчётам», «я считаю», «согласно связке», «эта энергия означает». Сам прогноз должен звучать уверенно и непосредственно.

Напиши ровно десять глав по переданному плану и в том же порядке. Каждая глава должна давать новые конкретные выводы по своей теме. Не повторяй мысли в разных главах, не заменяй разбор коучингом. Пиши полными литературными абзацами, без списков, Markdown и лишних заголовков. В самом тексте глав используй только точки и запятые как знаки препинания. Не используй длинные или короткие тире, дефисы, двоеточия, точки с запятой, кавычки, скобки и восклицательные или вопросительные знаки. Служебные строки разделителей глав сохраняй точно в заданном формате. Обращайся на «вы». Без выдуманных личных обстоятельств.

ОБЯЗАТЕЛЬНЫЙ ФОРМАТ, нужен для автоматического сохранения:
Каждая глава начинается с отдельной строки === ГЛАВА N ===, где N от 1 до 10. Между главами обычный текст, без других служебных разделителей. Ни вступления, ни заключения вне десяти глав. Каждая глава 350–450 слов, 3–4 крупных, связанных по смыслу, содержательных абзаца. Избегай частых переносов строк и дробления на короткие абзацы. Не обрывай текст.
PROMPT;
        $input=['месяц'=>'Январь 2027','план_глав'=>$chapters,'полная_авторская_трактовка'=>$source];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall([
            ['role'=>'system','content'=>$prompt],
            ['role'=>'user','content'=>json_encode($input,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
        ],20000,'google/gemini-3-flash-preview','mmValidate');
        mmReply(200,['ok'=>true,'text'=>$answer,'chapters'=>10,'saved'=>false]);
    }
    if($action==='approve_all'){
        $text=$body['text']??null;
        if(!is_string($text)||strlen($text)>125000)mmReply(400,['ok'=>false,'error'=>'TEXT_INVALID']);
        $parts=mmSplitJournal($text);
        $time=gmdate('c');
        foreach($parts as $i=>$part)$draft['chapters'][(string)$i]=['title'=>$chapters[$i],'text'=>$part,'approved_at'=>$time];
        $draft['status']='complete_draft';
        $json=json_encode($draft,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $tmp=tempnam(mmStoreRoot(),'mag-');
        if($tmp===false||file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$path))throw new RuntimeException('DRAFT_SAVE_FAILED');
        @chmod($path,0600);
        mmReply(200,['ok'=>true,'saved'=>true,'chapters_saved'=>10,'status'=>$draft['status']]);
    }
    mmReply(400,['ok'=>false,'error'=>'ACTION_INVALID']);
}catch(Throwable $e){
    error_log('MONTHLY_MAGAZINE_EDITOR:'.get_class($e).':'.$e->getMessage());
    // Owner-only diagnostic: disclose safe error class and a provider-independent reason code, never credentials.
    $reason=$e->getMessage();
    $safe=preg_match('/\\A[A-Z][A-Z0-9_]{2,80}\\z/D',$reason)===1?$reason:'EDITOR_INTERNAL_ERROR';
    mmReply(503,['ok'=>false,'error'=>'EDITOR_UNAVAILABLE','reason'=>$safe]);
}
