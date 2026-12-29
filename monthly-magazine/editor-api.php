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
function mmSource(int $personalYear,int $calendarMonth): array {
    $month=mmReduce($personalYear+$calendarMonth);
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

function mmStoreRoot(int $calendarMonth=1): string {
    $path=dirname(__DIR__,3).'/private/numi-account-20261031/'.($calendarMonth===1?'monthly-magazine-drafts':'monthly-magazine');
    if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('DRAFT_DIRECTORY_UNAVAILABLE');
    return $path;
}
function mmPath(int $personalYear,int $calendarYear,int $calendarMonth): string {
    return mmStoreRoot($calendarMonth).'/'.sprintf('%04d-%02d-%d-%d',$calendarYear,$calendarMonth,$personalYear,mmReduce($personalYear+$calendarMonth)).'.json';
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
    $calendarYear=(int)($body['calendar_year']??$_GET['calendar_year']??2027);
    $calendarMonth=(int)($body['calendar_month']??$_GET['calendar_month']??1);
    if($calendarYear!==2027||$calendarMonth<1||$calendarMonth>12)mmReply(400,['ok'=>false,'error'=>'CALENDAR_RANGE']);
    $monthNames=['','январь','февраль','март','апрель','май','июнь','июль','август','сентябрь','октябрь','ноябрь','декабрь'];
    $monthLabel=$monthNames[$calendarMonth];
    $monthGenitive=['','января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    $chapters[0]='Главная история '.$monthGenitive[$calendarMonth];
    [$personalMonth,$source]=mmSource($personalYear,$calendarMonth);
    $path=mmPath($personalYear,$calendarYear,$calendarMonth);
    $draft=is_file($path)?json_decode((string)file_get_contents($path),true):null;
    // Preserve any earlier owner drafts when switching future months to the
    // single private delivery directory. Saving moves only the edited copy.
    if(!is_array($draft) && $calendarMonth!==1){
        $legacy=dirname(__DIR__,3).'/private/numi-account-20261031/monthly-magazine-drafts/'.sprintf('%04d-%02d-%d-%d.json',$calendarYear,$calendarMonth,$personalYear,$personalMonth);
        if(is_file($legacy)){
            $candidate=json_decode((string)file_get_contents($legacy),true);
            if(is_array($candidate)&&($candidate['calendar_year']??null)===$calendarYear
              &&($candidate['calendar_month']??null)===$calendarMonth
              &&($candidate['personal_year']??null)===$personalYear
              &&($candidate['personal_month']??null)===$personalMonth)$draft=$candidate;
        }
    }
    // Previously approved January materials remain in the main content repository.
    // Read-only fallback makes them editable without regenerating or overwriting them.
    if(!is_array($draft)){
        $publishedDraft=dirname(__DIR__).'/data/monthly-magazine/'.sprintf('%04d-%02d-%d-%d',$calendarYear,$calendarMonth,$personalYear,$personalMonth).'.json';
        if(is_file($publishedDraft)){
            $candidate=json_decode((string)file_get_contents($publishedDraft),true);
            if(is_array($candidate)&&($candidate['calendar_year']??null)===$calendarYear
              &&($candidate['calendar_month']??null)===$calendarMonth
              &&($candidate['personal_year']??null)===$personalYear
              &&($candidate['personal_month']??null)===$personalMonth
              &&count($candidate['chapters']??[])===10)$draft=$candidate;
        }
    }
    if(!is_array($draft))$draft=[
        'schema_version'=>1,'product'=>'Большой разбор месяца','calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth,
        'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'status'=>'draft',
        'source'=>'data/year/odd/energy-'.$personalYear.'.txt','chapters'=>[]
    ];
    if($method==='GET'){
        $visibleDraft=$draft;
        unset($visibleDraft['important_dates']);
        mmReply(200,['ok'=>true,'calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth,'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'chapter_titles'=>$chapters,'draft'=>$visibleDraft]);
    }
    if($method!=='POST')mmReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    $action=(string)($body['action']??'');
    if($action==='generate_all'){
        $prompt=<<<'PROMPT'
Напиши большой персональный нумерологический журнал на УКАЗАННЫЙ В ДАННЫХ календарный месяц 2027 года для женщины. Основой служит ПОЛНАЯ АВТОРСКАЯ ТРАКТОВКА, которую тебе передали. Не заменяй её общими психологическими советами. Это глубокий прогноз о том, как прожить месяц благополучнее, использовать открывающиеся возможности и не совершить ошибок.

ПИШИ КАК ЧЕЛОВЕК. Ты опытный, уверенный, добрый и заботливый нумеролог. Читательница должна чувствовать, что с ней тепло и по душам разговаривает внимательная женщина, которая искренне желает ей добра, умеет утешить, вдохновить и вовремя серьёзно предупредить. Живой красивый литературный русский язык, интересные наблюдения, понятные сравнения, узнаваемые сцены из обычной жизни, подробности чувств, надежд и переживаний. Не говори с читательницей командным тоном, не зачитывай инструкцию, не сыпь комплиментами. Не используй канцелярит и штампы вроде внутреннего резонанса, аутентичности, центрированности, потоков, магического отклика мира. Пусть в тексте будет жизнь.

ОСНОВА ПРОГНОЗА. Изучи основной текст авторской трактовки и все её разделы. По каждой теме подробно объясни, какие возможности в ней заложены, какие ошибки опасны, какие реальные действия позволят улучшить ситуацию. Говори уверенно, с ясной практической направленностью. Не вставляй бесконечные оговорки. Если человеку стоит принять шанс, убедительно покажи, почему его нельзя упускать. Если действие способно навредить, предупреди твёрдо и настойчиво. Одновременно не добавляй событий, выводов, диагнозов, чужих мотивов и предсказаний, которых нет в исходной трактовке. Не обещай автоматически встречи, денежные поступления, разрывы, карьерные повышения или успех независимо от обстоятельств. Лучше раскрывай результат через выбор и поступки человека. Важно, чтобы у читательницы оставались надежда, опора и понимание, как действовать.

ПРИМЕРЫ. Не повторяй десять раз один совет слушать себя. Каждая глава должна рассказывать о новой стороне жизни. Создавай конкретные правдоподобные примеры, которые иллюстрируют авторский смысл. Подробно показывай ситуацию, эмоции женщины, выбор, возможную ошибку, более удачный поступок и разницу последствий. Это примеры, а не утверждения, что события точно случатся. Не требуй от читательницы наличия мужа, детей, живых родителей, партнёра, определённой профессии или дохода. Любовь и чувства важны и одинокой женщине, и женщине в отношениях. Семья может означать родителей, супруга, родственников, детей или просто близких людей. Пиши естественно, без перечисления всех семейных положений и без превращения главы в анкету.

РАЗНЫЕ ГЛАВЫ. Первая, главная жизненная история выбранного месяца. Вторая, возможности и хороший поворот. Третья, деньги, реальные условия заработка, финансовые решения. Четвёртая, работа и своё дело. Пятая, любовь, романтика, близость и чувства. Шестая, семья, друзья, родные люди, тепло и границы. Седьмая, самочувствие, восстановление сил, внутреннее состояние без медицинских диагнозов. Восьмая, главное предупреждение, ошибки и последствия. Девятая, жизненные развилки и важные действия. Десятая, глубокое, вдохновляющее и душевное завершение. В каждой главе используй относящиеся к теме части авторской трактовки. Не пересказывай один и тот же вывод в каждой главе. Если исходная тема короткая, раскрой её на нескольких разных жизненных примерах, не сочиняя новый нумерологический смысл.

КАК ГОВОРИТЬ О РИСКАХ. Не сглаживай настоящие предостережения. Можно уверенно сказать, что в определённой ситуации опасно игнорировать тревогу, позволять собой управлять или торопиться с согласием. Но чувство тревоги само по себе не доказывает, что человек или решение плохие. Не советуй заменять фактическую проверку интуицией, игнорировать врачей, психологов, финансовых специалистов, документы и расчёты. Не приписывай окружающим зависть или злой умысел без оснований. Серьёзный тон нужен для предупреждения об ошибках, а не для необоснованных категоричных предсказаний.

ОБЪЁМ И РИТМ. Напиши ПОЛНОЦЕННЫЙ БОЛЬШОЙ ЖУРНАЛ, а не краткие тезисы. Общий объём не менее 20 000 ЗНАКОВ С ПРОБЕЛАМИ. Целевой общий объём 30 000–40 000 ЗНАКОВ С ПРОБЕЛАМИ. Если не удаётся достичь цели, всё равно не заканчивай журнал короче 20 000 знаков, расширяй главы за счёт новых конкретных примеров из тех же авторских смыслов, а не повторений. Десять равноценных больших глав, ориентир 3 000–4 000 знаков каждая. В каждой главе 3–4 крупных абзаца, разделённых пустой строкой, с полноценными историями и живыми деталями. Не делай одну длинную простыню, но и не дроби на множество маленьких абзацев. Не сокращай последние главы. Избегай повторяющихся открытий и окончаний, не пиши одинаковых выводов другими словами. Содержание и качество важнее механического набора знаков.

СТИЛЬ И ПУНКТУАЦИЯ. В самом литературном тексте используй ТОЛЬКО ТОЧКИ И ЗАПЯТЫЕ. Никаких длинных тире, коротких тире, дефисов, двоеточий, кавычек, скобок, восклицательных и вопросительных знаков. Без списков и Markdown. Обращайся на вы. НИКОГДА не показывай читательнице методику, формулы, расчёты, числа личного года или месяца, номер связки, значения исходных показателей, названия чисел или энергий. Не рассказывай, как нумеролог получил прогноз, не используй фразы я считаю, согласно моим расчётам, исходная трактовка говорит.

КАЛЕНДАРНЫЕ ДАТЫ. Не указывай конкретные дни месяца как удачные, опасные или подходящие для каких-либо действий. Не добавляй отдельный раздел с датами. Не обещай будущие события как гарантированные. Не упоминай нейросети и генерацию.

ФОРМАТ. Текст содержит ровно десять глав в порядке переданного плана. Каждая начинается с отдельной служебной строки === ГЛАВА 1 ===, затем === ГЛАВА 2 === и так до === ГЛАВА 10 ===. Первая строка всего ответа обязательно === ГЛАВА 1 ===. Эти строки являются техническим исключением из правила о пунктуации. Перед первым маркером и после последнего абзаца десятой главы ничего не добавляй. Отдавай сразу весь готовый журнал.
PROMPT;
        $input=['месяц'=>$monthLabel.' '.$calendarYear,'календарный_год'=>$calendarYear,'календарный_месяц'=>$calendarMonth,'личный_год'=>$personalYear,'личный_месяц'=>$personalMonth,'план_глав'=>$chapters,'полная_авторская_трактовка'=>$source];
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
        if(is_file($path) && !is_file($path.'.before-dates-removal.bak') && !copy($path,$path.'.before-dates-removal.bak'))
            throw new RuntimeException('DRAFT_BACKUP_FAILED');
        unset($draft['important_dates']);
        $draft['status']='complete_draft';
        $json=json_encode($draft,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $tmp=tempnam(mmStoreRoot($calendarMonth),'mag-');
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

