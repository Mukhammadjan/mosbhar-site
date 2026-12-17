<?php
// one-time: download UAE city photos from Unsplash into /img, then delete itself
$imgs=['dubai'=>'lMo2HjtoUpM','abudhabi'=>'kZ1zThg6G40','sharjah'=>'Xd9ogILiu8s'];
header('Content-Type: text/plain');
foreach($imgs as $n=>$id){
  $ch=curl_init("https://unsplash.com/photos/$id/download?force=true&w=1200&q=72&fm=jpg&fit=crop&h=900");
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_FOLLOWLOCATION=>1,CURLOPT_TIMEOUT=>60,CURLOPT_USERAGENT=>'Mozilla/5.0']);
  $d=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);$t=curl_getinfo($ch,CURLINFO_CONTENT_TYPE);curl_close($ch);
  if($c==200&&strpos($t,'image')!==false&&strlen($d)>20000){file_put_contents(__DIR__."/img/$n.jpg",$d);echo "$n OK ".strlen($d)."\n";}
  else echo "$n FAIL $c $t ".strlen($d)."\n";
}
@unlink(__FILE__);
