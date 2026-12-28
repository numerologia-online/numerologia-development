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

function mmImportantDates(int $py,int $month,int $year): array {
    $reduce=static function(int $n): int {while($n>9)$n=array_sum(array_map('intval',str_split((string)$n)));return $n?:9;};
    $rules=[
      ['financial_risk','risk','Деньги и необдуманные траты',[8,4],[5,9],'деньги','Риск импульсивных решений, ненужных обязательств и трат ради впечатления. Раскрыть, что опасно именно для этой связки месяца.'],
      ['conflict_risk','risk','Осторожнее со словами и конфликтами',[5,9],[1,7],'отношения','Не провоцировать разрыв, не говорить обидное на эмоциях, помнить о личных границах.'],
      ['documents_risk','risk','Документы и важные решения',[4,8],[3,5],'решения','Перепроверить юридические и финансовые условия, избегать спешки.'],
      ['overload_risk','risk','Берегите силы',[7,9],[5,8],'ресурс','Не переутомляться, делегировать, предусмотреть время на отдых; не ставить диагнозы.'],
      ['financial_chance','chance','Возможности для денег и дела',[8,1],[1,8],'деньги','Разумные переговоры, предложение сотрудничества, начало подготовленного дела без обещания гарантированного дохода.'],
      ['heart_to_heart','good','Дни душевных разговоров',[2,6],[2,3,6],'отношения','Обсуждение чувств, честные договорённости, восстановление близости и уважение границ.'],
      ['initiative','chance','Время действовать',[1,3],[1,5,8],'дело','Сделать конкретный первый шаг, не откладывать важную инициативу и оценивать реальные условия.'],
      ['celebrate','good','Когда порадовать себя',[3,6],[3,6],'радость','Творчество, свидания, маленькие удовольствия без чувства вины и ненужных расходов.'],
      ['rest','good','Дни для отдыха и восстановления',[7,2],[2,7],'ресурс','Оставить время для тишины, отдыха, восстановления сна и личного пространства.'],
      ['love','good','Любовь и близкие люди',[6,2],[2,6],'отношения','Домашнее тепло, искренность, благодарность близким; учитывать положение одинокой женщины.'],
      ['serendipity','chance','Не упустите необычную возможность',[3,5],[1,5],'шанс','Внимательно рассмотреть новое предложение или знакомство, не обещая чудес и не игнорируя проверку фактов.'],
    ];
    $pm=$reduce($py+$month);$total=cal_days_in_month(CAL_GREGORIAN,$month,$year);
    $matches=[];
    foreach(range(1,$total) as $day){
        $personalDay=$reduce($pm+$day);
        $universalDay=$reduce($day+$month+array_sum(array_map('intval',str_split((string)$year))));
        foreach($rules as $index=>$rule){
            if(in_array($personalDay,$rule[3],true)&&in_array($universalDay,$rule[4],true)){
                $rank=['risk'=>0,'chance'=>1,'good'=>2][$rule[1]];
                $matches[$day][]=compact('index','rank','personalDay','universalDay');
            }
        }
    }
    $byRule=[];$marked=[];
    foreach($matches as $day=>$choices){
        usort($choices,static fn($a,$b)=>($a['rank']<=>$b['rank'])?:($a['index']<=>$b['index']));
        $chosen=$choices[0];$index=$chosen['index'];
        $date=sprintf('%02d.%02d.%04d',$day,$month,$year);
        $byRule[$index][]=['day'=>(int)$day,'date'=>$date,'personal_day'=>$chosen['personalDay'],'universal_day'=>$chosen['universalDay']];
        $marked[]=$date;
    }
    $groups=[];
    foreach($rules as $index=>$rule){
        if(empty($byRule[$index]))continue;
        $rows=$byRule[$index];
        $groups[]=['id'=>$rule[0],'status'=>$rule[1],'title'=>$rule[2],'theme'=>$rule[5],
          'guidance'=>$rule[6],'dates'=>array_column($rows,'date'),'days'=>array_column($rows,'day')];
    }
    $themes=[
      1=>['дело','шанс','решения','деньги'],
      2=>['отношения','ресурс','радость','деньги'],
      3=>['радость','шанс','дело','отношения'],
      4=>['решения','деньги','ресурс','дело'],
      5=>['шанс','дело','отношения','деньги'],
      6=>['отношения','радость','ресурс','деньги'],
      7=>['ресурс','решения','отношения','шанс'],
      8=>['деньги','дело','решения','ресурс'],
      9=>['ресурс','отношения','решения','шанс']
    ];
    $themeOrder=$themes[$pm];
    $sortScore=static function(array $g)use($themeOrder):int{
        $position=array_search($g['theme'],$themeOrder,true);
        return $position===false?9:(int)$position;
    };
    usort($groups,static function($a,$b)use($sortScore,$rules):int{
        $statusOrder=['risk'=>0,'chance'=>1,'good'=>2];
        $score=$sortScore($a)<=>$sortScore($b);
        if($score!==0)return $score;
        $rank=$statusOrder[$a['status']]<=>$statusOrder[$b['status']];
        if($rank!==0)return $rank;
        $aIndex=array_search($a['id'],array_column($rules,0),true);
        $bIndex=array_search($b['id'],array_column($rules,0),true);
        return $aIndex<=>$bIndex;
    });
    $selected=[];$count=0;
    foreach($groups as $g){
        if(count($selected)>=3)break;
        if($count+count($g['dates'])>12)continue;
        $selected[]=$g;$count+=count($g['dates']);
    }
    $marked=[];
    foreach($selected as $g)foreach($g['dates'] as $date)$marked[]=$date;
    sort($marked,SORT_STRING);
    return ['method'=>'monthly-magazine-significant-v3','calendar_year'=>$year,'calendar_month'=>$month,
      'personal_year'=>$py,'personal_month'=>$pm,'marked_dates'=>$marked,'groups'=>$selected];
}
function mmDatesPrompt(): string {
    return <<<'PROMPT'
Напиши литературный раздел «Ваши важные даты месяца» для авторского большого нумерологического журнала. Это продолжение уже написанных десяти глав, а не новый отдельный ежедневник.

Тебе переданы подготовленные системой категории, календарные даты и полная авторская трактовка связки месяца. Ни одного числа нельзя добавлять, заменять, сдвигать, удалять или пересчитывать. Используй ТОЛЬКО категории, которые реально пришли, и только присвоенные каждой категории даты. Ни одного нового предупреждения, которое противоречит исходнику или категориям.

ДЛЯ КАЖДОЙ КАТЕГОРИИ напиши отдельную глубокую, интересную, нежную, очень практическую трактовку примерно 900–1300 знаков, в двух или трёх хороших абзацах. Говори с женщиной как внимательный опытный нумеролог, умеющий предупредить без запугивания. Покажи, что в эти даты особенно важно, какую реальную ошибку избежать, что желательно сделать и почему именно в контексте главной истории этого месяца. Учитывай любовь и одиночество, разные семейные обстоятельства и доходы без предположений о биографии. Не повторяй дословно одни и те же пассажи из месяца в месяц. Не превращай текст в список сухих советов.

Технический формат строго:
=== ДАТЫ 1 ===
Два-три полноценных литературных абзаца БЕЗ заголовков и календарных чисел.
=== ДАТЫ 2 ===
Следующие два-три литературных абзаца.
Один маркер и один раздел на каждую переданную категорию, без иных разделов. Система САМА автоматически добавит после генерации точные заголовки и числа из расчёта, поэтому НЕ ПИШИ заголовки, строку ДАТЫ и конкретные числа в своём ответе. Строго сохраняй порядок смысловых категорий. В литературных абзацах без списков, без длинных тире, без формул и математических объяснений, без утверждений о гарантированных событиях. Маркеры, заголовки и строка ДАТЫ являются служебными исключениями из требования к стилю. Не добавляй ничего до первого маркера или после последнего абзаца.
PROMPT;
}
function mmAssembleDates(string $raw,array $groups): string {
    $raw=trim($raw);
    preg_match_all('/^=== ДАТЫ ([1-9][0-9]*) ===[ \\t]*$/mu',$raw,$found,PREG_OFFSET_CAPTURE);
    if(count($found[0])!==count($groups))throw new RuntimeException('DATES_SECTION_COUNT');
    $parts=[];
    foreach($found[0] as $i=>$entry){
        if((int)$found[1][$i][0]!==$i+1)throw new RuntimeException('DATES_SECTION_ORDER');
        $from=$entry[1]+strlen($entry[0]);
        $to=$i+1<count($found[0])?$found[0][$i+1][1]:strlen($raw);
        $prose=trim(substr($raw,$from,$to-$from));
        if(mb_strlen($prose)<450||mb_strlen($prose)>4000)throw new RuntimeException('DATES_SECTION_LENGTH');
        if(preg_match('/\\b\\d{1,2}\\.\\d{1,2}\\.\\d{4}\\b/u',$prose))
          throw new RuntimeException('DATES_EXTRA_CALENDAR_DATE');
        $parts[]='=== ДАТЫ '.($i+1)." ===\n".$groups[$i]['title']."\nДАТЫ: ".implode(', ',$groups[$i]['dates'])."\n".$prose;
    }
    return mmValidateDates(implode("\n\n",$parts),$groups);
}
function mmValidateDates(string $raw,array $groups): string {
    $raw=trim($raw);
    preg_match_all('/^=== ДАТЫ ([1-9][0-9]*) ===[ \\t]*$/mu',$raw,$found,PREG_OFFSET_CAPTURE);
    if(count($found[0])!==count($groups))throw new RuntimeException('DATES_SECTION_COUNT');
    foreach($found[0] as $i=>$entry){
        if((int)$found[1][$i][0]!==$i+1)throw new RuntimeException('DATES_SECTION_ORDER');
        $from=$entry[1]+strlen($entry[0]);
        $to=$i+1<count($found[0])?$found[0][$i+1][1]:strlen($raw);
        $part=trim(substr($raw,$from,$to-$from));
        if(mb_strlen($part)<450||mb_strlen($part)>4500)throw new RuntimeException('DATES_SECTION_LENGTH');
        $lines=preg_split('/\\R/u',$part);
        if(trim($lines[0]??'')!==$groups[$i]['title'])throw new RuntimeException('DATES_CATEGORY_CHANGED');
        $expected='ДАТЫ: '.implode(', ',$groups[$i]['dates']);
        if(trim($lines[1]??'')!==$expected)throw new RuntimeException('DATES_NUMBERS_CHANGED');
        if(preg_match('/\\b\\d{1,2}\\.\\d{1,2}\\.\\d{4}\\b/u',implode("\n",array_slice($lines,2))))throw new RuntimeException('DATES_EXTRA_CALENDAR_DATE');
    }
    return $raw;
}

function mmStoreRoot(): string {
    $path=dirname(__DIR__,3).'/private/numi-account-20261031/monthly-magazine-drafts';
    if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('DRAFT_DIRECTORY_UNAVAILABLE');
    return $path;
}
function mmPath(int $personalYear,int $calendarYear,int $calendarMonth): string {
    return mmStoreRoot().'/'.sprintf('%04d-%02d-%d-%d',$calendarYear,$calendarMonth,$personalYear,mmReduce($personalYear+$calendarMonth)).'.json';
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
    $dates=mmImportantDates($personalYear,$calendarMonth,$calendarYear);
    if($method==='GET')mmReply(200,['ok'=>true,'important_dates'=>$dates,'calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth,'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'chapter_titles'=>$chapters,'draft'=>$draft]);
    if($method!=='POST')mmReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    $action=(string)($body['action']??'');
    if($action==='generate_dates'){
        if(!count($dates['groups']))mmReply(400,['ok'=>false,'error'=>'NO_IMPORTANT_DATES']);
        $input=['месяц'=>$monthLabel.' '.$calendarYear,'связка'=>$personalYear.'-'.$personalMonth,
          'авторская_трактовка_месяца'=>$source,'группы_дат'=>$dates['groups']];
        $validator=static fn($text,$finish)=>$finish==='stop'?mmAssembleDates((string)$text,$dates['groups']):throw new RuntimeException('DATES_GENERATION_INCOMPLETE');
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall([['role'=>'system','content'=>mmDatesPrompt()],
          ['role'=>'user','content'=>json_encode($input,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]],
          9500,'google/gemini-3-flash-preview',$validator);
        mmReply(200,['ok'=>true,'text'=>$answer,'groups'=>count($dates['groups']),'saved'=>false]);
    }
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

ВАЖНЫЕ ДАТЫ. Основной журнал сохраняется как десять глав для связки личного года и личного месяца. НЕ ПРИДУМЫВАЙ конкретные календарные числа, опасные даты или удачные даты. Важные даты для общей связки личного года и личного месяца будут отдельно добавлены в этот же журнал по готовому расчёту. Не генерируй их в основных десяти главах. Не вставляй случайные даты или выдуманные расчёты в текст глав. Не обещай будущие события как гарантированные. Не упоминай нейросети и генерацию.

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
        $datesText=$body['dates_text']??($draft['important_dates']['text']??'');
        if(!is_string($datesText)||strlen($datesText)>70000)mmReply(400,['ok'=>false,'error'=>'DATES_TEXT_INVALID']);
        if($datesText==='')mmReply(400,['ok'=>false,'error'=>'DATES_REQUIRED']);
        $datesText=mmValidateDates($datesText,$dates['groups']);
        $time=gmdate('c');
        foreach($parts as $i=>$part)$draft['chapters'][(string)$i]=['title'=>$chapters[$i],'text'=>$part,'approved_at'=>$time];
        $draft['important_dates']=['method'=>$dates['method'],'groups'=>$dates['groups'],'text'=>$datesText,'approved_at'=>$datesText!==''?$time:null];
        $draft['status']='complete_draft_with_dates';
        $json=json_encode($draft,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $tmp=tempnam(mmStoreRoot(),'mag-');
        if($tmp===false||file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$path))throw new RuntimeException('DRAFT_SAVE_FAILED');
        @chmod($path,0600);
        mmReply(200,['ok'=>true,'saved'=>true,'chapters_saved'=>10,'dates_saved'=>$datesText!==''?'yes':'no','status'=>$draft['status']]);
    }
    mmReply(400,['ok'=>false,'error'=>'ACTION_INVALID']);
}catch(Throwable $e){
    error_log('MONTHLY_MAGAZINE_EDITOR:'.get_class($e).':'.$e->getMessage());
    // Owner-only diagnostic: disclose safe error class and a provider-independent reason code, never credentials.
    $reason=$e->getMessage();
    $safe=preg_match('/\\A[A-Z][A-Z0-9_]{2,80}\\z/D',$reason)===1?$reason:'EDITOR_INTERNAL_ERROR';
    mmReply(503,['ok'=>false,'error'=>'EDITOR_UNAVAILABLE','reason'=>$safe]);
}
