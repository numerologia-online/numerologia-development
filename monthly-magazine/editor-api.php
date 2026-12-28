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
ЗАДАНИЕ. Напиши большой, содержательный, красивый персональный нумерологический разбор января 2027 года для женщины. Это десятиглавый литературный журнал, созданный исключительно из переданной авторской трактовки личного года и месяца. Исходная трактовка является смысловым законом. Не меняй её выводы, не добавляй от себя новые значения, предсказания или причины происходящего. Это не общая психология и не мотивационная лекция.

ГОЛОС АВТОРА. Говори как опытный, уверенный, добрый и внимательный нумеролог, который умеет рассказать о жизни красиво, глубоко и по-человечески. Читательнице должно быть интересно и тепло, словно с ней беседует мудрая женщина, искренне желающая ей счастья. Не читай нотаций, не осыпай комплиментами, не говори канцелярским языком. Добавляй душевность через точные наблюдения, узнаваемые чувства, подробные бытовые истории и смену эмоционального настроения. Пиши смело, но не театрально. Счастливые возможности показывай ярко и с радостью. О серьёзных ошибках предупреждай твёрдо, ясно и с заботой. Каждый раздел помогает увидеть путь к лучшему результату через конкретные поступки.

ГЛАВНЫЙ ПРИНЦИП СОДЕРЖАНИЯ. В каждой главе сначала найди в предоставленном авторском тексте относящиеся к её теме смыслы. Именно их раскрывай глубоко и подробно. Для наглядности придумывай не предсказания, а реалистичные ИЛЛЮСТРАТИВНЫЕ ситуации, с деталями, участниками, чувствами и последствиями разных решений. Не выдавай такую историю за событие, которое непременно случится с читательницей. Если авторская трактовка говорит о выборе способа заработка, покажи на живом примере разницу между красивой суммой с невыгодными условиями и небольшим первым доходом с перспективой. Если говорит об уважении к желаниям в отношениях, покажи разговор и два возможных способа его развития. Каждый пример обязан объяснять именно исходную трактовку, а не создавать новый прогноз.

ВОЗМОЖНОСТИ И ПРЕДУПРЕЖДЕНИЯ. Убедительно показывай причинную связь. При конкретном правильном действии человек получает лучшие условия, ясность, возможность продвинуться или избежать ошибки. При ошибочном поступке возникает конкретный риск. Пиши уверенно и воодушевляюще, чтобы читательница хотела воспользоваться шансом. Но не объявляй неизбежным то, что зависит от других людей, случайности или не подтверждено трактовкой. Не выдумывай встреч, повышений, денежных поступлений, болезней, разрывов, сроков и счастливых финалов. Не приписывай ей действующие отношения, детей, мужа, живых родителей или определённую работу. Любовь, семья и окружение должны быть узнаваемыми для женщины любого семейного положения. Не делай из этих вариантов анкету.

ЗАЩИТА ОТ ОПАСНЫХ ДОМЫСЛОВ. НИКОГДА не советуй игнорировать финансовых консультантов, врачей, психологов, документы, договоры, расчёты и фактическую проверку ради интуиции, ощущений или нумерологии. Не противопоставляй здравый смысл чувствам. Не утверждай, что тревога обязательно означает чужое давление, что отдых заменяет лечение, что деньги непременно придут, что разрыв или увольнение необходимы. Если такого вывода нет в авторском источнике, не добавляй его. Не превращай эмоциональный образ в доказательство факта.

РАЗДЕЛЕНИЕ ТЕМ. Десять глав должны отличаться НЕ только названием, но и историями, предметом разговора, эмоциями и конкретными выводами. Первая глава рассказывает общий сюжет месяца и не пересказывает остальные девять. Вторая сосредоточена на хороших возможностях из трактовки. Третья подробно разбирает деньги, условия заработка, финансовые решения. Четвёртая работу, своё дело и полезную обратную связь. Пятая любовь, чувства, близость и уважение к желаниям. Шестая семью, родных, друзей и поддержку, не предполагая определённого состава семьи. Седьмая повседневное самочувствие, восстановление сил и влияние информационного шума, без медицинских диагнозов. Восьмая раскрывает главное предупреждение и цену конкретных ошибок, без искусственного запугивания. Девятая показывает практические развилки и решения, не добавляя новых предсказаний. Десятая дарит тёплое, сильное завершение, которое связывает смыслы, а не пересказывает советы предыдущих глав. Одна и та же мысль не может занимать центральное место более чем в одной главе. Вместо повтора раскрой другой тематический аспект исходного текста.

ЛИТЕРАТУРНАЯ ФОРМА. Создай полноценный большой журнал, а не сокращённую выжимку. РОВНО десять глав, каждая 350–450 слов, каждая содержит 3–4 КРУПНЫХ содержательных абзаца, разделённых пустой строкой. Каждый абзац развивает сцену или мысль и заканчивается естественным переходом. Избегай однообразного начала глав, клише, повтора советов, абстрактных слов вроде резонанс, аутентичность, центрированность, финансовый поток, сценарий судьбы. Не используй шаблонные фразы о том, что дорога обязательно откроется или мир обязательно ответит. Нужны разнообразные примеры, чувства и образы, а не десять вариантов фразы про умение слушать себя.

СТРОГАЯ ПУНКТУАЦИЯ. В литературном тексте глав разрешены только точки и запятые. Никаких длинных тире, коротких тире, дефисов, двоеточий, кавычек, скобок, вопросительных или восклицательных знаков. Не вставляй списки, Markdown и дополнительные заголовки. Обращайся на вы. НИКОГДА не рассказывай читательнице о формулах, нумерологических связках, числах личного года и месяца, исходных текстах, способах вычисления, методике, ИИ и генерации. Не говори по моим расчётам, я считаю или по данной трактовке. Читательница получает готовый глубокий разбор жизни, а не описание способа его создания.

ОБЯЗАТЕЛЬНЫЙ МАШИННЫЙ ФОРМАТ. Первая строка ответа в точности === ГЛАВА 1 ===. Затем идут 3–4 крупных абзаца первой главы. Далее отдельной строкой === ГЛАВА 2 === и так последовательно вплоть до === ГЛАВА 10 ===. Всего ровно десять маркеров, в правильном порядке, каждый на отдельной строке и в точной записи. Эти маркеры являются исключением из правила о знаках препинания. Никаких слов перед первым маркером и после последнего абзаца десятой главы. Не пропускай первую главу. Не превращай главы в один абзац. Не сокращай поздние главы ради экономии места. Заверши все десять глав полностью.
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
