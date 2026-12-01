<?php
declare(strict_types=1);
// Only local fixtures, never a production database or AI provider.
$dir=$argv[1];
require $dir.'/core.php';
require $dir.'/store.php';
require $dir.'/moment-love-paid.php';
require $dir.'/fulfillment.php';
function verify(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
$future=(new DateTimeImmutable($today))->modify('+1 month')->format('Y-m-d');
$input=['product_code'=>'moment_question','question_id'=>'money-001','birth_date'=>'1990-04-15','question_date'=>$future];
$resource='moment:money-001:1990-04-15:'.$future;
$regular=naCatalogResolve($input,false);$club=naCatalogResolve($input,true);
verify($regular['price_kopeks']===10000&&$club['price_kopeks']===4900,'WRONG_PRICE');
verify($regular['resource_id']===$resource&&$regular['availability']==='NOT_LAUNCHED'&&!momPaidReady($regular),'FLAG_NOT_CLOSED');
verify(momPaidParse('moment:money-002:1990-04-15:'.$future)===null,'UNAPPROVED_QUESTION');
verify(momPaidParse('moment:money-001:1990-02-31:'.$future)===null,'INVALID_DATE_ACCEPTED');
file_put_contents($dir.'/moment-money001-sales-enabled','money001-v1');
$quote=naCatalogResolve($input,false);
verify(momPaidReady($quote),'QUOTE_NOT_READY');
$cart=naCartResolve([$input],true,static fn()=>false,[], 'momPaidReady');
verify($cart['fulfillment_ready']&&$cart['total_kopeks']===4900,'CART_NOT_READY');
verify(momPaidParse('moment:love-001:1990-04-15:1991-04-15:'.$today)['id']==='love-001','LOVE_PARSE_REGRESSION');
$called=0;
try {momPaidEnsure($resource,static function()use(&$called){$called++;throw new RuntimeException('FIXTURE_FAILURE');});throw new LogicException('FAILURE_NOT_PROPAGATED');}
catch(RuntimeException $e){verify($e->getMessage()==='FIXTURE_FAILURE','WRONG_GENERATION_FAILURE');}
verify(momPaidRead($resource)===null&&$called===1,'FAILURE_CREATED_ANSWER');
$answer=str_repeat('Тестовый ответ. ',35);
$first=momPaidEnsure($resource,static function()use(&$called,$answer){$called++;return $answer;});
$second=momPaidEnsure($resource,static function(){throw new LogicException('DUPLICATE_GENERATION');});
verify($first===$answer&&$second===$answer&&$called===2,'CACHE_NOT_REUSED');
$doc=naMaterialBuild('moment_question',$resource);
verify(($doc['sections'][0]['paragraphs'][0]??null)===$answer,'MATERIAL_NOT_READABLE');
unlink($dir.'/moment-money001-sales-enabled');
verify(!momPaidReady(naCatalogResolve($input,false)),'FLAG_NOT_CLOSED_AGAIN');
verify(naMaterialBuild('moment_question',$resource)===$doc,'PAID_MATERIAL_LOST');
echo "PRICE_100_49_OK\nCLOSED_FLAG_AND_CACHE_FIXTURE_OK\nNO_REAL_PAYMENT_OR_MODEL_CALLS\n";
