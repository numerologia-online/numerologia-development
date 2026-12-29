<?php
declare(strict_types=1);
// Exercise the actual pure helper without loading the production API or its account services.
$source=file_get_contents('account-service/public/numi-monthly-magazine.php');
$start=strpos($source,'function numiMonthlyLink(');
$end=strpos($source,"\ntry {",$start);
if($start===false||$end===false)throw new RuntimeException('HELPER_MISSING');
eval(substr($source,$start,$end-$start));
function numiJanuaryLink(string $date): array {return numiMonthlyLink($date,2027,1);}
function referenceReduce(int $n): int {
    while($n>9){$sum=0;foreach(str_split((string)$n) as $digit)$sum+=(int)$digit;$n=$sum;}
    return $n ?: 9;
}
function yearReference(int $day,int $month): array {
    $reference=new DateTimeImmutable('2027-01-01',new DateTimeZone('UTC'));
    $birthday=new DateTimeImmutable(sprintf('2027-%02d-%02d',$month,$day),new DateTimeZone('UTC'));
    $beforeDays=($month===1)?$day-1:31;
    $afterDays=31-$beforeDays;
    $year=($month===1 && $afterDays >= $beforeDays) ? 2027 : 2026;
    $yearDigits=array_sum(array_map('intval',str_split((string)$year)));
    $personal=referenceReduce($day+$month+$yearDigits);
    return [$personal,referenceReduce($personal+1)];
}
if(numiJanuaryLink('1986-09-09')!==[1,2])throw new RuntimeException('SEPTEMBER_EXAMPLE');
if(numiJanuaryLink('1986-01-08')!==[2,3])throw new RuntimeException('JANUARY_EIGHTH_MAJORITY');
if(numiJanuaryLink('1986-06-03')!==[1,2])throw new RuntimeException('JUNE_THIRD');
if(numiJanuaryLink('1986-01-16')!==[1,2])throw new RuntimeException('JANUARY_SIXTEENTH');
if(numiJanuaryLink('1986-01-17')!==[1,2])throw new RuntimeException('JANUARY_SEVENTEENTH');
if(numiJanuaryLink('1986-01-01')!==yearReference(1,1))throw new RuntimeException('FIRST_JANUARY');
if(numiJanuaryLink('1986-01-02')!==yearReference(2,1))throw new RuntimeException('SECOND_JANUARY');
$count=0;
for($year=1950;$year<=2020;$year+=5)for($month=1;$month<=12;$month++)for($day=1;$day<=31;$day++){
    if(!checkdate($month,$day,$year))continue;
    $actual=numiJanuaryLink(sprintf('%04d-%02d-%02d',$year,$month,$day));
    if($actual!==yearReference($day,$month))throw new RuntimeException('MISMATCH '.$day.'.'.$month.'.'.$year);
    $count++;
}
if(!str_contains($source,"numiMonthlyLink((string)\$claim['birth_date'],\$calendarYear,\$calendarMonth)"))throw new RuntimeException('FROZEN_DATE_NOT_USED');
echo "PASS January majority cycles and birthdays: $count\n";

$root=sys_get_temp_dir().'/numi-monthly-'.bin2hex(random_bytes(6));
mkdir($root.'/www/site/api',0777,true);
mkdir($root.'/private/numi-account-20261031/monthly-magazine',0777,true);
$testSource=str_replace("new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow'))", "new DateTimeImmutable('2027-01-08',new DateTimeZone('Europe/Moscow'))", $source);
file_put_contents($root.'/www/site/api/numi-monthly-magazine.php',$testSource);
$core= <<<'CORE'
<?php
function naHeaders(){}
function naReply($code,$data){echo json_encode($data);exit;}
function naCurrent($db){return ['id'=>'test','birth_date'=>'1986-09-09','display_name'=>'Test'];}
function naTestOwner($account){return true;}
function naAllowedOrigins(){return [];}
class MockStatement {
    public function execute($a){}
    public function fetchColumn(){return 1;}
    public function fetch($mode){return getenv('TEST_CLAIM')==='1' ? ['birth_date'=>'1986-09-09','personal_year'=>2,'personal_month'=>3] : false;}
}
class MockDatabase {
    public function exec($q){}
    public function prepare($q){return new MockStatement();}
}
function naDB(){return new MockDatabase();}
if(!function_exists('mb_strlen')){function mb_strlen($s){return strlen($s);}}
CORE;
file_put_contents($root.'/private/numi-account-20261031/core.php',$core);
for($year=1;$year<=9;$year++){
    $month=$year===9?1:$year+1;$chapters=[];
    for($i=0;$i<10;$i++)$chapters[(string)$i]=['title'=>"$year-$month",'text'=>str_repeat('a',700)];
    file_put_contents($root."/private/numi-account-20261031/monthly-magazine/2027-01-$year-$month.json",json_encode(['calendar_year'=>2027,'calendar_month'=>1,'personal_year'=>$year,'personal_month'=>$month,'chapters'=>$chapters]));
}
$runner=$root.'/run.php';
file_put_contents($runner,'<?php $_SERVER["REQUEST_METHOD"]=getenv("TEST_METHOD");require __DIR__."/www/site/api/numi-monthly-magazine.php";');
foreach([['GET','1','open'],['GET','0','ready_to_open'],['POST','0','open']] as [$method,$claim,$expected]){
    $cmd='TEST_METHOD='.escapeshellarg($method).' TEST_CLAIM='.escapeshellarg($claim).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg($runner);
    $answer=json_decode((string)shell_exec($cmd),true);
    if(($answer['state']??null)!==$expected)throw new RuntimeException('API_STATE_FAILED '.$method.' '.$claim);
    if($expected==='open'&&(($answer['birth_date']??null)!=='09.09.1986'||($answer['chapters'][0]['title']??null)!=='1-2'))throw new RuntimeException('FROZEN_DATE_API_FAILED');
}
echo "PASS old frozen claim and owner GET/POST use correct journal\n";



// Compare every day of each 2027 calendar month with the two cycle numbers
// used by the annual report. The later cycle wins ties.
$count=0;
for($birthYear=1980;$birthYear<=1988;$birthYear++)for($birthMonth=1;$birthMonth<=12;$birthMonth++)for($birthDay=1;$birthDay<=31;$birthDay++){
    if(!checkdate($birthMonth,$birthDay,$birthYear))continue;
    for($calendarMonth=1;$calendarMonth<=12;$calendarMonth++){
        $days=(int)(new DateTimeImmutable(sprintf('2027-%02d-01',$calendarMonth)))->format('t');
        $old=0;$new=0;
        for($d=1;$d<=$days;$d++){
            if($calendarMonth>$birthMonth || ($calendarMonth===$birthMonth && $d >= $birthDay))$new++;
            else $old++;
        }
        $cycleYear=$new >= $old?2027:2026;
        $py=referenceReduce($birthDay+$birthMonth+array_sum(array_map('intval',str_split((string)$cycleYear))));
        $expected=[$py,referenceReduce($py+$calendarMonth)];
        $actual=numiMonthlyLink(sprintf('%04d-%02d-%02d',$birthYear,$birthMonth,$birthDay),2027,$calendarMonth);
        if($actual!==$expected)throw new RuntimeException('YEAR_MONTH_MISMATCH');
        $count++;
    }
}
echo "PASS all months and birthday dates: $count\n";

// Exercise the real endpoint for every 2027 month with a simulated Moscow clock.
for($calendarMonth=1;$calendarMonth<=12;$calendarMonth++){
    $date=sprintf('2027-%02d-08',$calendarMonth);
    $testSource=str_replace("new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow'))", "new DateTimeImmutable('$date',new DateTimeZone('Europe/Moscow'))", $source);
    file_put_contents($root.'/www/site/api/numi-monthly-magazine.php',$testSource);
    [$py,$pm]=numiMonthlyLink('1986-09-09',2027,$calendarMonth);
    $file=$root.'/private/numi-account-20261031/monthly-magazine/'.sprintf('2027-%02d-%d-%d.json',$calendarMonth,$py,$pm);
    if($calendarMonth!==1){
        $answer=json_decode((string)shell_exec('TEST_METHOD=POST TEST_CLAIM=0 '.escapeshellarg(PHP_BINARY).' '.escapeshellarg($runner)),true);
        if(($answer['state']??null)!=='content_pending')throw new RuntimeException('MISSING_CONTENT_STATE_'.$calendarMonth);
        $chapters=[];
        for($i=0;$i<10;$i++)$chapters[(string)$i]=['title'=>"$py-$pm",'text'=>str_repeat('a',700)];
        file_put_contents($file,json_encode(['calendar_year'=>2027,'calendar_month'=>$calendarMonth,'personal_year'=>$py,'personal_month'=>$pm,'chapters'=>$chapters]));
    }
    foreach([['GET','1'],['POST','0']] as [$method,$claim]){
        $cmd='TEST_METHOD='.escapeshellarg($method).' TEST_CLAIM='.escapeshellarg($claim).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg($runner);
        $answer=json_decode((string)shell_exec($cmd),true);
        if(($answer['state']??null)!=='open'||($answer['calendar_month']??null)!==$calendarMonth
          ||($answer['chapters'][0]['title']??null)!=="$py-$pm")throw new RuntimeException('MONTH_API_FAILED_'.$calendarMonth);
    }
}
echo "PASS endpoint with frozen date, missing content and all twelve months\n";
