<?php
declare(strict_types=1);
// Pure calculation module. No network, payment, storage writes or deployment.
function nf25Date(string $iso): DateTimeImmutable {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$iso,new DateTimeZone('UTC'));
    if(!$d || $d->format('Y-m-d')!==$iso || (int)$d->format('Y')<1900)
        throw new InvalidArgumentException('INVALID_DATE');
    return $d;
}
function nf25Sum(int $n): int {
    return array_sum(array_map('intval',str_split((string)$n)));
}
function nf25R9(int $n): int {
    while($n>9)$n=nf25Sum($n);
    return $n?:9;
}
function nf25DayNumbers(string $birth,string $date): array {
    $b=nf25Date($birth);$d=nf25Date($date);
    if($b>$d)throw new InvalidArgumentException('FUTURE_BIRTH');
    $bd=(int)$b->format('j');$bm=(int)$b->format('n');$by=(int)$b->format('Y');
    $y=(int)$d->format('Y');$m=(int)$d->format('n');$day=(int)$d->format('j');
    // Match personal-day-feature.js: this daily formula uses the calendar year.
    $py=nf25R9($bd+$bm+nf25Sum($y));$pm=nf25R9($py+$m);
    $pd=nf25R9($pm+$day);$ud=nf25R9($day+$m+nf25Sum($y));
    $life=nf25Sum($bd)+nf25Sum($bm)+nf25Sum($by);
    while($life>9&&!in_array($life,[11,22,33],true))$life=nf25Sum($life);
    return ['day'=>$pd,'energy'=>($pd+$pm+$ud+$bd+$m-1)%22+1,
        'position'=>($life+$bd+$day+nf25Sum($by)-1)%31+1];
}
function nf25Window(string $asOf,string $point): array {
    $from=nf25Date($asOf);$weekday=(int)$from->format('N');$count=1;
    switch($point){
        case 'today':break;
        case 'tomorrow':$from=$from->modify('+1 day');break;
        case 'week_remaining':$count=8-$weekday;break;
        case 'next_week':$from=$from->modify('+'.(8-$weekday).' days');$count=7;break;
        case 'next_seven_days':$count=7;break;
        case 'weekend':
            if($weekday<=6){$from=$from->modify('+'.(6-$weekday).' days');$count=2;}
            break;
        default:throw new InvalidArgumentException('INVALID_WINDOW');
    }
    $out=[];
    for($i=0;$i<$count;$i++)$out[]=$from->modify('+'.$i.' days')->format('Y-m-d');
    return $out;
}
function nf25Text(mixed $value,int $limit): string {
    if(!is_string($value)||trim($value)==='')throw new RuntimeException('HINT_NOT_READY');
    return mb_substr(trim($value),0,$limit,'UTF-8');
}
function nf25Notes(mixed $value,int $limit): array {
    if(!is_array($value))return [];
    return array_map(static fn($v)=>mb_substr(trim($v),0,$limit,'UTF-8'),
        array_slice(array_values(array_filter($value,static fn($v)=>is_string($v)&&trim($v)!=='')),0,3));
}
// The host supplies existing trusted matrix, period and day-bank readers.
// $periodReading($birth,$date,$kind) returns ['number'=>int,'text'=>string].
// $dayReading($energy,$position) returns the existing daily bank entry.
function nf25Payload(array $spec,string $id,string $birth,string $asOf,array $matrix,
    callable $periodReading,callable $dayReading): array {
    if(nf25Date($birth)>nf25Date($asOf))throw new InvalidArgumentException('FUTURE_BIRTH');
    $q=null;
    foreach($spec['questions']??[] as $candidate)if(($candidate['id']??null)===$id){$q=$candidate;break;}
    if(!$q||count($q['indicators']??[])!==3)throw new InvalidArgumentException('INVALID_QUESTION');
    $items=[];$daysCache=[];$periodCache=[];
    foreach($q['indicators'] as $i=>$entry){
        if(($entry['priority']??null)!==$i+1)throw new RuntimeException('INVALID_PRIORITY');
        $point=$entry['point'];$def=$spec['pointDefinitions'][$point]??null;
        if(!$def)throw new RuntimeException('UNKNOWN_POINT');
        $item=['приоритет'=>$i+1,'показатель'=>$def['label']??$point];
        switch($def['kind']){
            case 'matrix':
                $value=$matrix;
                foreach($def['path'] as $key){
                    if(!is_array($value)||!array_key_exists($key,$value))throw new RuntimeException('MATRIX_POINT_MISSING');
                    $value=$value[$key];
                }
                if(!is_int($value)||$value<1||$value>22)throw new RuntimeException('INVALID_MATRIX_POINT');
                $item['число']=$value;
                break;
            case 'period':
                $date=$point==='next_month'?nf25Date($asOf)->modify('first day of next month')->format('Y-m-d'):$asOf;
                $kind=$point==='year'?'year':'month';
                $key=$kind.'|'.$date;
                $hint=$periodCache[$key]??= $periodReading($birth,$date,$kind);
                $n=$hint['number']??null;
                if(!is_int($n)||$n<1||$n>9)throw new RuntimeException('INVALID_PERIOD');
                $item['показатель']=['year'=>'личный год','month'=>'личный месяц','next_month'=>'следующий личный месяц'][$point];
                $item+=['число'=>$n,'дата периода'=>$date,'авторская трактовка'=>nf25Text($hint['text']??null,6000)];
                break;
            case 'day':
            case 'window':
                $dates=nf25Window($asOf,$point);$compact=count($dates)>1;
                $item['показатель']=['today'=>'выбранный день','tomorrow'=>'следующий день',
                    'week_remaining'=>'оставшиеся дни текущей недели','next_week'=>'следующая календарная неделя',
                    'next_seven_days'=>'семь ближайших дней','weekend'=>'ближайшие выходные'][$point];
                $days=[];
                foreach($dates as $date){
                    $numbers=nf25DayNumbers($birth,$date);
                    $key=$numbers['energy'].'|'.$numbers['position'];
                    $hint=$daysCache[$key]??= $dayReading($numbers['energy'],$numbers['position']);
                    $days[]=['дата'=>$date,'число дня'=>$numbers['day'],
                        'числа авторского расчёта'=>[$numbers['energy'],$numbers['position']],
                        'авторская трактовка'=>nf25Text($hint['text']??null,$compact?900:3000),
                        'что поддержит'=>nf25Notes($hint['todayNeed']??[],$compact?180:450),
                        'чего избегать'=>nf25Notes($hint['todayAvoid']??[],$compact?180:450)];
                }
                $item['дни']=$days;
                break;
            default:throw new RuntimeException('INVALID_POINT_KIND');
        }
        $items[]=$item;
    }
    return ['вопрос'=>$q['title'],'дата отсчёта'=>$asOf,'задача ответа'=>$q['answerFocus'],'показатели'=>$items];
}
function nf25Messages(array $payload,string $approvedPrompt,string $supplement): array {
    if(trim($approvedPrompt)===''||trim($supplement)==='')throw new RuntimeException('PROMPT_NOT_READY');
    return [['role'=>'system','content'=>$approvedPrompt."\n\n".$supplement],
        ['role'=>'user','content'=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
