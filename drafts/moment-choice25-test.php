<?php
require __DIR__.'/moment-choice25.php';
momChoiceAudit();$n=0;
foreach(momChoiceQuestions() as $q)foreach(['1986-09-09','1992-02-29','1977-11-22','2000-09-10'] as $birth)foreach(['2026-12-16','2027-01-07'] as $date){
  $m=momChoiceMessages($q['id'],$birth,$date);
  $p=json_decode($m[1]['content'],true,32,JSON_THROW_ON_ERROR);
  if(count($p['показатели'])!==count($q['indicators'])||array_column($p['показатели'],'приоритет')!==range(1,count($q['indicators']))||$p['вопрос']!==$q['title'])throw new RuntimeException('CHOICE_PAYLOAD');
  if($q['window']!==null&&empty($p['периоды_для_сравнения']))throw new RuntimeException('CHOICE_WINDOW');
  if($q['id']==='choice-006'&&count($p['периоды_для_сравнения'])!==2)throw new RuntimeException('CHOICE_TWO_DAYS');
  $n++;
}
if(momChoiceQuestionId('choice-026'))throw new RuntimeException('CHOICE_ID');
echo 'CHOICE_CALCULATIONS_OK '.$n.PHP_EOL;
