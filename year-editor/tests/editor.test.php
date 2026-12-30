<?php
declare(strict_types=1);
$root=sys_get_temp_dir().'/numi-year-test-'.bin2hex(random_bytes(5));
mkdir($root.'/www/site/year-editor',0777,true);
mkdir($root.'/www/site/data/year/odd',0777,true);
mkdir($root.'/private/numi-account-20261031',0777,true);
copy('year-editor/api.php',$root.'/www/site/year-editor/api.php');
$source="# Энергия 1\n\n## Год\n\n### Описание\n".str_repeat('Основная авторская трактовка года. ',8)."\n\n## Связка 1-1\n\n### Деньги\n".str_repeat('Авторская трактовка финансов. ',8)."\n";
file_put_contents($root.'/www/site/data/year/odd/energy-1.txt',$source);
$core= <<<'CORE'
<?php
function naDB(){return null;}
function naCurrent($db){return ['id'=>'test'];}
function naTestOwner($account){return getenv('TEST_OWNER')==='1';}
function naAllowedOrigins(){return ['https://example.test'];}
if(!function_exists('mb_strlen')){function mb_strlen($s){return strlen($s);}}
CORE;
file_put_contents($root.'/private/numi-account-20261031/core.php',$core);
file_put_contents($root.'/private/numi-account-20261031/moment-love001.php',"<?php\nfunction niCloudCall(\$messages,\$limit,\$model,\$validator){return \$validator(str_repeat('Sample text ',100),'stop');}\n");
$runner=$root.'/run.php';
file_put_contents($runner,'<?php $_SERVER["REQUEST_METHOD"]="GET";if(getenv("TEST_CHECK"))$_GET["check"]=1;$_GET["section"]=getenv("TEST_SECTION")?:"year";require __DIR__."/www/site/year-editor/api.php";');
function runEditor(string $runner,string $owner,string $section,string $check=''): array {
    $cmd='TEST_OWNER='.escapeshellarg($owner).' TEST_SECTION='.escapeshellarg($section).' TEST_CHECK='.escapeshellarg($check).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg($runner);
    $data=json_decode((string)shell_exec($cmd),true);if(!is_array($data))throw new RuntimeException('JSON_FAILED');return $data;
}
$unauth=runEditor($runner,'0','year');if(($unauth['error']??'')!=='OWNER_ONLY'||isset($unauth['source']))throw new RuntimeException('OWNER_CHECK_FAILED');
$check=runEditor($runner,'1','year','1');if(($check['owner']??false)!==true)throw new RuntimeException('CHECK_FAILED');
$year=runEditor($runner,'1','year');if(!str_contains($year['source']??'','## Год')||str_contains($year['source'],'## Связка'))throw new RuntimeException('YEAR_SOURCE_FAILED');
$link=runEditor($runner,'1','1');if(!str_contains($link['source']??'','## Связка 1-1')||str_contains($link['source'],'## Год'))throw new RuntimeException('LINK_SOURCE_FAILED');
$invalid=runEditor($runner,'1','../../bad');if(($invalid['error']??'')!=='SELECTION_INVALID')throw new RuntimeException('SELECTION_CHECK_FAILED');
if(file_get_contents($root.'/www/site/data/year/odd/energy-1.txt')!==$source)throw new RuntimeException('LIVE_SOURCE_MODIFIED');
echo "PASS owner access, source selection, path validation and unchanged annual source\n";
