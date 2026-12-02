#!/usr/bin/env python3
"""Run the existing wallet fixture setup against staged money25 code.

Requires a disposable local MySQL database numi_money_fixture and a
complete isolated private snapshot. Never run on REG.RU. No provider calls.
"""
from pathlib import Path
import tempfile
import subprocess
import sys

HERE=Path(__file__).resolve().parent
if len(sys.argv)!=2:
    raise SystemExit("Usage: wallet-check.py /tmp/.../private")
private=Path(sys.argv[1]).resolve()
if not private.is_dir() or Path("/tmp") not in private.parents:
    raise SystemExit("Only /tmp staging copies are allowed")
if (private/"moment-money25-sales-enabled").exists():
    raise SystemExit("Money25 marker must be absent")
if not (private/"moment-money001-sales-enabled").is_file():
    raise SystemExit("Existing money001 staging marker missing")
base=(HERE.parent/"money001-sales"/"check.php").read_text(encoding="utf-8")
anchor="$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');"
if base.count(anchor)!=1:
    raise SystemExit("Existing wallet test setup changed")
setup=base.split(anchor,1)[0]
tail=r"""
$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
$future=(new DateTimeImmutable($today))->modify('+1 month')->format('Y-m-d');
$input=['product_code'=>'moment_question','question_id'=>'money-002','birth_date'=>'1990-04-15','question_date'=>$future];
$firstInput=array_replace($input,['question_id'=>'money-001']);
$resource=naCatalogResolve($input,false)['resource_id'];
moneyCheck(momPaidReady(naCatalogResolve($firstInput,false)),'FIRST_QUESTION_REGRESSION');
moneyCheck(!momPaidReady(naCatalogResolve($input,false)),'NEW_FLAG_NOT_CLOSED');
moneyCheck(momPaidParse('moment:money-026:1990-04-15:'.$future)===null,'UNAPPROVED_QUESTION');
moneyCheck(momPaidParse('moment:money-002:1990-02-31:'.$future)===null,'INVALID_DATE_ACCEPTED');
$love=['product_code'=>'moment_question','question_id'=>'love-001','birth_date'=>'1990-04-15','other_date'=>'1991-04-15','question_date'=>$today];
moneyCheck(count(momPaidQuestions())===25&&naRealWalletQuote($db,$acc,$love,'momPaidReady')['ready'],'LOVE_REGRESSION');
$marker=$dir.'/moment-money25-sales-enabled';
file_put_contents($marker,'money25-v1');
try{
  for($n=1;$n<=25;$n++){
    $id=sprintf('money-%03d',$n);
    $item=array_replace($input,['question_id'=>$id]);
    $regular=naCatalogResolve($item,false);$club=naCatalogResolve($item,true);
    moneyCheck($regular['price_kopeks']===10000&&$club['price_kopeks']===4900,'WRONG_PRICE_'.$id);
    moneyCheck(momPaidReady($regular)&&momPaidReady($club),'NOT_READY_'.$id);
    moneyCheck($regular['resource_id']==='moment:'.$id.':1990-04-15:'.$future,'WRONG_RESOURCE_'.$id);
  }
  $balance=naRealWalletBalance($db,$a);
  moneyCheck(naRealWalletBalance($db,$b)===0,'EMPTY_WALLET_REQUIRED');
  moneyReject(fn()=>momPaidPurchase($db,$acc,$config,$input,'money25-fixture-failure-01',10000,
      static fn()=>throw new RuntimeException('FIXTURE_FAILURE')),'REAL_MATERIAL_NOT_READY');
  moneyCheck(naRealWalletBalance($db,$a)===$balance&&momPaidRead($resource)===null,'FAILURE_DEBITED_OR_CACHED');
  moneyReject(fn()=>momPaidPurchase($db,$foreign,$config,$input,'money25-fixture-empty-01',10000,
      static fn()=>throw new LogicException('MUST_NOT_GENERATE')),'REAL_INSUFFICIENT_BALANCE');
  $answer=str_repeat('Синтетический ответ. ',30);
  $first=momPaidPurchase($db,$acc,$config,$input,'money25-fixture-buy-001',10000,static fn()=>$answer);
  moneyCheck($first['price_kopeks']===10000&&$first['balance_kopeks']===$balance-10000,'REGULAR_DEBIT');
  foreach(['money25-fixture-buy-001','money25-fixture-buy-002'] as $key){
    $again=momPaidPurchase($db,$acc,$config,$input,$key,10000,static fn()=>throw new LogicException('DUPLICATE_GENERATION'));
    moneyCheck($again['already_purchased']&&$again['entitlement_id']===$first['entitlement_id']&&$again['balance_kopeks']===$first['balance_kopeks'],'DUPLICATE_DEBIT');
  }
  $doc=naMaterialBuild('moment_question',$resource);
  moneyCheck($doc===$first['material'],'MATERIAL_NOT_READABLE');
  moneyCheck(naMaterialEntitlement($db,$foreign,$first['entitlement_id'])===null,'FOREIGN_ACCESS');
  moneyCheck(naMaterialEntitlement($db,$acc,$first['entitlement_id'])!==null,'OWN_ACCESS_MISSING');
  naRealWalletBuy($db,$acc,$config,['product_code'=>'club_month'],'money25-fixture-club-001',static fn()=>true);
  $other=array_replace($input,['question_id'=>'money-025']);
  $quote=naRealWalletQuote($db,$acc,$other,'momPaidReady');
  moneyCheck($quote['ready']&&$quote['club_active']&&$quote['price_kopeks']===4900,'CLUB_PRICE');
  $balance=naRealWalletBalance($db,$a);
  $second=momPaidPurchase($db,$acc,$config,$other,'money25-fixture-club-buy',4900,static fn()=>$answer);
  moneyCheck($second['price_kopeks']===4900&&$second['balance_kopeks']===$balance-4900,'CLUB_DEBIT');
  moneyCheck($second['entitlement_id']!==$first['entitlement_id'],'SEPARATE_QUESTIONS');
  $order=$db->prepare("SELECT amount_kopeks FROM numi_orders WHERE account_id=? AND product_code='moment_question' ORDER BY amount_kopeks");
  $order->execute([$a]);
  moneyCheck(array_map('intval',$order->fetchAll(PDO::FETCH_COLUMN))===[4900,10000],'WRONG_ORDER_AMOUNTS');
  naRealWalletInvariant($db,$a);
}finally{
  if(is_file($marker))unlink($marker);
}
moneyCheck(!momPaidReady(naCatalogResolve($input,false)),'FLAG_NOT_CLOSED_AGAIN');
moneyCheck(momPaidReady(naCatalogResolve($firstInput,false)),'FIRST_FLAG_CHANGED');
moneyCheck(naMaterialBuild('moment_question',$resource)===$doc,'PAID_MATERIAL_LOST');
echo "MONEY25_WALLET_100_49_FAILURE_RETRY_OWNERSHIP_ROLLBACK_OK\n";
"""
with tempfile.TemporaryDirectory(prefix="money25-wallet-") as tmp:
    script=Path(tmp)/"wallet.php"
    script.write_text(setup+anchor+tail.split(anchor,1)[-1],encoding="utf-8")
    subprocess.run(["php",str(script),str(private)],check=True)
