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
// Exercise generate and save against a local PHP server with a fake provider.
$port=random_int(25000,45000);
$env=$_ENV;$env['TEST_OWNER']='1';
$server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'-t',$root.'/www/site'],[['pipe','r'],['file',$root.'/server.log','a'],['file',$root.'/server.log','a']],$pipes,null,$env);
if(!is_resource($server))throw new RuntimeException('SERVER_START_FAILED');
try {
    $base='http://127.0.0.1:'.$port.'/year-editor/api.php';
    $ready=false;
    for($i=0;$i<40;$i++){if(@file_get_contents($base.'?check=1')!==false){$ready=true;break;}usleep(50000);}
    if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
    $post=function(array $payload,string $origin)use($base): array {
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nOrigin: ".$origin."\r\n",'content'=>json_encode($payload),'ignore_errors'=>true]]);
        $result=json_decode((string)file_get_contents($base,false,$context),true);if(!is_array($result))throw new RuntimeException('POST_INVALID_JSON');return $result;
    };
    $params=['variant'=>'odd','personal_year'=>1,'section'=>'year'];
    $denied=$post($params+['action'=>'generate'],'https://other.test');if(($denied['error']??'')!=='ORIGIN_DENIED')throw new RuntimeException('ORIGIN_CHECK_FAILED');
    $made=$post($params+['action'=>'generate'],'https://example.test');if(!($made['ok']??false)||!is_string($made['text']??null))throw new RuntimeException('GENERATION_FAILED');
    if(is_file($root.'/private/numi-account-20261031/year-editor-drafts/odd-1-year.json'))throw new RuntimeException('GENERATION_SAVED_UNEXPECTEDLY');
    $saved=$post($params+['action'=>'save','text'=>$made['text']],'https://example.test');if(!($saved['saved']??false))throw new RuntimeException('SAVE_FAILED');
    $read=json_decode((string)file_get_contents($base.'?variant=odd&personal_year=1&section=year'),true);
    if(($read['draft']['text']??null)!==$made['text']||($read['draft']['status']??null)!=='draft')throw new RuntimeException('DRAFT_READBACK_FAILED');
    if(file_get_contents($root.'/www/site/data/year/odd/energy-1.txt')!==$source)throw new RuntimeException('LIVE_SOURCE_MODIFIED');
    echo "PASS owner generation and save with isolated drafts and unchanged live source\n";
}finally{proc_terminate($server);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($server);}
