<?php
require __DIR__.'/moment-work25.php';
momWorkAudit();$n=0;
foreach(momWorkQuestions() as $q)foreach(['1986-09-09','1992-02-29','1977-11-22','2000-09-10'] as $birth)foreach(['2026-12-16','2027-01-07'] as $date){
  $m=momWorkMessages($q['id'],$birth,$date);
  $p=json_decode($m[1]['content'],true,32,JSON_THROW_ON_ERROR);
  if(count($p['показатели'])!==count($q['indicators'])||array_column($p['показатели'],'приоритет')!==range(1,count($q['indicators']))||$p['вопрос']!==$q['title'])throw new RuntimeException('WORK_PAYLOAD');
  if($q['window']!==null&&empty($p['периоды_для_сравнения']))throw new RuntimeException('WORK_WINDOW');
  $n++;
}
if(momWorkQuestionId('work-026'))throw new RuntimeException('WORK_ID');
echo 'WORK_CALCULATIONS_OK '.$n.PHP_EOL;
