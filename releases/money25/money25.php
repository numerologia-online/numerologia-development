<?php
declare(strict_types=1);
// Server-only extension. Copy to private account directory on staging;
// neither this module nor the generated catalog is a public HTTP entry point.
require_once __DIR__.'/moment-money001.php';

function momMoney25Questions(): array {
    static $list=null;
    if($list!==null)return $list;
    $raw=file_get_contents(__DIR__.'/moment-money25-questions.json');
    if(!is_string($raw))throw new RuntimeException('MONEY25_CATALOG_UNAVAILABLE');
    $items=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($items)||count($items)!==25)throw new RuntimeException('MONEY25_CATALOG_INVALID');
    $next=[];
    foreach($items as $item){
        $id=$item['id']??null;$title=$item['title']??null;
        if(!is_string($id)||!preg_match('/^money-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)
            ||isset($next[$id])||!is_string($title)||trim($title)==='')throw new RuntimeException('MONEY25_CATALOG_INVALID');
        $next[$id]=$title;
    }
    $list=$next;
    return $list;
}
function momMoney25Chapter(int $energy,string $chapter): array {
    // Match the existing Matrix UI's authored point mappings.
    $bank=naMaterialJson('knowledge/full-report/sections/energy-'.$energy.'.json');
    if(($bank['id']??null)!==$energy)throw new RuntimeException('MONEY25_MATRIX_SOURCE_INVALID');
    $section=$bank['sections'][$chapter]??null;
    if(!is_array($section)||empty($section['paragraphs']))throw new RuntimeException('MONEY25_MATRIX_SOURCE_UNAVAILABLE');
    return naMaterialParagraphs($section['paragraphs']);
}
function momMoney25Purpose(int $energy): string {
    $path=dirname(__DIR__).'/numi-life-sources-20261116/general.json';
    if(!is_file($path)||is_link($path)||filesize($path)>2000000)throw new RuntimeException('MONEY25_PURPOSE_UNAVAILABLE');
    $bank=json_decode((string)file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    $text=$bank['readings'][(string)$energy]??null;
    if(($bank['scope']??null)!=='general'||!is_string($text)||trim($text)==='')throw new RuntimeException('MONEY25_PURPOSE_INVALID');
    return $text;
}
function momMoney25DayContext(string $birth,string $asOf): array {
    // Match the existing Personal Day feature. Calendar-year day calculation
    // is separate from the birthday-relative yearly/monthly reading.
    [$by,$bm,$bd]=momLoveDate($birth);
    [$y,$m,$d]=momLoveDate($asOf);
    $digits=static fn(int $n):int=>array_sum(array_map('intval',str_split((string)$n)));
    $year=momLoveR9($bd+$bm+$digits($y));
    $month=momLoveR9($year+$m);
    $day=momLoveR9($month+$d);
    $universal=momLoveR9($d+$m+$digits($y));
    $life=$digits($bd)+$digits($bm)+$digits($by);
    while($life>9&&!in_array($life,[11,22,33],true))$life=$digits($life);
    $energy=(($day+$month+$universal+$bd+$m-1)%22)+1;
    $position=(($life+$bd+$d+$digits($by)-1)%31)+1;
    $path=dirname(__DIR__).'/numi-personal-day-v20261130/bank.json';
    if(!is_file($path)||is_link($path)||filesize($path)>20000000)throw new RuntimeException('MONEY25_DAY_SOURCE_UNAVAILABLE');
    $bank=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    $entry=$bank[$energy][$position]??null;
    if(!is_array($entry)||!is_string($entry['text']??null)||trim($entry['text'])==='')throw new RuntimeException('MONEY25_DAY_SOURCE_INVALID');
    return ['личный_день_1_9'=>$day,'трактовка_дня'=>$entry['text'],
        'что_сделать'=>$entry['todayNeed']??[],'чего_избегать'=>$entry['todayAvoid']??[]];
}
function momMoney25Messages(string $id,string $birth,?string $date,string $today): array {
    // Reuse the approved private system prompt and calculations without
    // copying the first prompt or author's interpretation banks to GitHub.
    $title=momMoney25Questions()[$id]??null;
    if($id==='money-001'||$title===null)throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    $messages=momMoney001Messages($birth,$date,$today);
    $asOf=$date??$today;
    $data=json_decode($messages[1]['content'],true,32,JSON_THROW_ON_ERROR);
    $points=$data['показатели']['показатели_матрицы_1_22']??null;
    if(!is_array($points))throw new RuntimeException('MONEY25_BASE_DATA_INVALID');
    $left=$points['день_рождения']??null;
    $top=$points['месяц_рождения']??null;
    $purpose=$points['общее_предназначение']??null;
    foreach([$left,$top,$purpose] as $n)if(!is_int($n)||$n<1||$n>22)throw new RuntimeException('MONEY25_MATRIX_POINTS_INVALID');
    $data['вопрос']=$title;
    $data['показатели']['авторские_трактовки_матрицы']=[
        'день_рождения'=>momMoney25Chapter($left,'impression'),
        'месяц_рождения'=>momMoney25Chapter($top,'trueSelf'),
        'общее_предназначение'=>momMoney25Purpose($purpose)
    ];
    $data['показатели']['режим']=$date===null?'текущий период':'выбранная дата';
    if(in_array($id,['money-002','money-009','money-017','money-025'],true))
        $data['показатели']['дополнительный_анализ_дня']=momMoney25DayContext($birth,$asOf);
    // Keep the approved tone, internal-methodology restriction, period priority
    // and length guidance. Remove the purchase-only instruction, not the
    // original prompt file. Fail closed if its expected structure changed.
    $system=$messages[0]['content'];
    $system=preg_replace('/Ответь строго на вопрос «[^»]+»\./u','Ответь строго на вопрос из поля «вопрос».',$system,1,$first);
    $system=preg_replace('/^Сначала осмысли общий характер года,[^\r\n]*(?:\r?\n|$)/mu',
        "Сначала оцени характер года, затем месяца и их сочетания. Если передана трактовка дня, уточни вывод по ней. Отвечай именно на выбранный вопрос, а не на тему крупной покупки. Для вопросов о сроках объясняй выбранный период, не придумывай расчёты других дат. Используй авторские трактовки Матрицы только как индивидуальное уточнение. Финансовая рекомендация условна: учитывай фактические доходы, расходы и риски, не обещай результат по числам.\n",
        $system,1,$second);
    if($first!==1||$second!==1||!is_string($system))throw new RuntimeException('MONEY25_BASE_PROMPT_CHANGED');
    $messages[0]['content']=$system;
    $messages[1]['content']=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    return $messages;
}
function momMoney25Generate(string $id,string $birth,?string $date,string $today): string {
    return niCloudCall(momMoney25Messages($id,$birth,$date,$today),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
