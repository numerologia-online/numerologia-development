<?php
declare(strict_types=1);
require __DIR__.'/moment-family25.php';
$rows=momFamilyQuestions();if(count($rows)!==25)throw new RuntimeException('FAMILY_COUNT');
$first=[];$seen=[];$n=0;
foreach($rows as $q){
    $a=$q['indicators'];
    if(count($a)<4||count($a)>5||count(array_unique($a))!==count($a)||isset($first[$a[0]]))throw new RuntimeException('FAMILY_PRIORITY');
    $first[$a[0]]=true;
    foreach($seen as $b){
       $x=array_slice($a,0,3);$y=array_slice($b,0,3);sort($x);sort($y);
       if(array_slice($a,0,2)===array_slice($b,0,2)||$x===$y||count(array_intersect($a,$b))/min(count($a),count($b))>=.75)throw new RuntimeException('FAMILY_OVERLAP '.$q['id']);
    }
    $seen[]=$a;
    foreach([['1986-09-09','1984-01-21'],['1992-02-29','1980-07-14'],['1977-11-22','1988-08-08'],['2000-09-10','1999-03-19']] as [$w,$m]){
       foreach(['2026-12-16','2027-01-07'] as $date){
          $data=json_decode(momFamilyMessages($w,$m,$date,$q['id'])[1]['content'],true,32,JSON_THROW_ON_ERROR);
          if(count($data['показатели'])!==count($a)||array_column($data['показатели'],'приоритет')!==range(1,count($a)))throw new RuntimeException('FAMILY_PAYLOAD');
          $n++;
       }
    }
}
if(momFamilyQuestionId('family-999')||momFamilyQuestionEnabled('family-999'))throw new RuntimeException('FAMILY_INVALID_ID');
echo 'FAMILY_CALCULATIONS_OK '.$n.PHP_EOL;
