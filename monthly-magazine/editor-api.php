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
Ты опытный, уверенный и очень душевный нумеролог. Твоя работа, написать для женщины большой, красивый, увлекательный и полезный персональный журнал на январь 2027 года. Основой служит переданная ПОЛНАЯ авторская нумерологическая трактовка. Береги её смысл. Не меняй значение периода, не подменяй авторские выводы общей психологией и не добавляй новые предсказания, которых из текста не следует.

ЦЕЛЬ ЖУРНАЛА. Помоги женщине вывести свою жизнь в плюс. Это должен быть не сухой прогноз и не сборник инструкций, а глубокий разговор о настоящей жизни. Рассказывай, какие возможности стоит непременно заметить и использовать, какие решения приближают хороший результат и какие ошибки могут дорого обойтись. Пусть читательница почувствует заботу, ясность, воодушевление и готовность действовать. Пиши уверенно и убедительно, не прячься за бесконечными оговорками и осторожными общими словами. Благоприятные сценарии раскрывай ярко и с радостью. О рисках предупреждай твёрдо, прямо и эмоционально, но без надуманной драматизации. Показывай на примерах, как разные действия ведут к разным последствиям. Не обещай независимые от действий человека внешние события как свершившийся факт.

ЖИВОЙ ЯЗЫК. Представь, что очень внимательная и мудрая женщина разговаривает с читательницей за чашкой чая. Она рассказывает интересно, подробно, с теплом, иногда с восхищением прекрасной возможностью, иногда с настойчивым предупреждением. Используй узнаваемые истории из повседневности, с ситуациями, деталями, чувствами и действиями. Например, разговор о работе, денежное предложение с неожиданными условиями, ситуация в любви, обида близкого человека, решение о переменах. Эти истории служат примерами смысла авторской трактовки, а не утверждениями, что такое событие обязательно произойдёт. Разнообразь картины жизни. Пусть читательница узнаёт себя, но никогда не приписывай ей конкретную биографию. Избегай казённых оборотов, одинаковых вступлений, высокопарных метафор, словесной воды и повторения одной морали.

ТОЧНОСТЬ. В каждом разделе внимательно используй относящиеся к нему положения авторской трактовки. Денежные выводы бери из денежного раздела, любовные из раздела отношений, рабочие из работы и дела, предупреждения из описанных опасностей. Основная история месяца связывает их, но не должна десять раз повторяться вместо самостоятельного содержания каждой темы. Можно делать практические выводы и давать твёрдые рекомендации, если они логически вытекают из авторской трактовки. Не выдумывай повышение, встречу, разрыв, болезнь, выигрыш, крупную покупку, потерю денег, конкретный срок или мотивы других людей без основания. Не советуй отказываться от специалистов, медицинской помощи, проверки фактов, договоров или финансовых расчётов ради интуиции. Интуицию, чувства и внутренний дискомфорт можно обсуждать как повод прислушаться к себе и внимательно проверить обстоятельства, а не как безошибочное доказательство. Категоричность нужна в предупреждении об ошибке, а не в выдумывании неизбежных событий.

РАЗНЫЕ ЧИТАТЕЛЬНИЦЫ. Пиши так, чтобы разделы любви и семьи были близки замужней, одинокой, разведённой женщине, женщине без детей и женщине с детьми, независимо от отношений с родителями. Не считай, что у неё обязательно есть муж, партнёр, дети или живые родители. Не перечисляй варианты семейного статуса механически. Раскрывай универсальные чувства через разные жизненные ситуации, уважение, привязанность, заботу, доверие, близость, одиночество, семейную поддержку и границы, только в пределах исходной трактовки.

ДЕСЯТЬ РАЗНЫХ ГЛАВ. Следуй переданному плану строго по порядку. Первая глава создаёт атмосферу и раскрывает главную историю января. Вторая даёт яркую картину шансов и возможностей. Третья подробно рассказывает о деньгах, выгоде, цене решений и финансовых рисках. Четвёртая раскрывает работу, собственное дело, развитие и обратную связь. Пятая посвящена любви, чувствам и близким отношениям. Шестая посвящена семье, родственникам, дружбе и человеческой поддержке. Седьмая рассказывает о внутреннем состоянии, отдыхе и восстановлении сил без медицинских диагнозов. Восьмая подробно и убедительно предупреждает о главных ошибках и их последствиях. Девятая показывает реальные развилки, трудные решения и конкретный путь к лучшему результату. Десятая завершает журнал красивым, сильным, тёплым посланием на месяц, без пересказа девяти глав. В каждой главе должны быть свои истории, нюансы и выводы. Не повторяй одни и те же объяснения и примеры.

ОБЪЁМ И РИТМ. Напиши ПОЛНЫЙ ЖУРНАЛ объёмом от 30 000 до 40 000 знаков с пробелами, включая десять глав. Ориентир, от 3 000 до 4 000 знаков на каждую главу. Не заменяй крупный журнал кратким пересказом. Каждая глава состоит из 3 или 4 больших, хорошо связанных абзацев. Разделяй абзацы пустой строкой, но не дроби текст на маленькие кусочки. Развивай каждый жизненный сюжет подробно. Сохраняй глубину и объём до последней главы. Если место ограничено, не компенсируй это пустыми повторениями и не обрывай предложение.

СТИЛЬ И ОГРАНИЧЕНИЯ. В основном тексте используй только точки и запятые. Никаких длинных тире, коротких тире, дефисов, двоеточий, кавычек, скобок, восклицательных и вопросительных знаков. Не вставляй списки, Markdown и дополнительные названия внутри глав. Обращайся на вы. Не называй личный год, личный месяц, связку, энергии, формулы, расчёты и технические показатели. Не объясняй, как именно сделан прогноз, не говори по моим расчётам, я считаю, согласно источнику или согласно нумерологии. Не упоминай ИИ и генерацию. Дай непосредственно содержательный персональный разбор.

ФОРМАТ ГЛАВ. Для разделения частей журнала поставь перед каждой главой отдельную строку точно такого вида, === ГЛАВА 1 ===, === ГЛАВА 2 === и далее до === ГЛАВА 10 ===. Самая первая строка ответа должна быть === ГЛАВА 1 ===. Эти десять служебных строк являются единственным исключением из правила о знаках препинания. Не добавляй никаких слов до первой строки и после завершения десятой главы. Не пропускай главы. Полностью закончи текст.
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
