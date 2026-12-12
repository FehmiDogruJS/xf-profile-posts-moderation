<?php
/**
 * Standalone test for the suspicious-content detector (no XenForo needed).
 * Usage: php tests/detector_test.php
 */
namespace fdjs\ProfilePostsModeration;

$GLOBALS['failures'] = 0;
require __DIR__ . '/../upload/src/addons/fdjs/ProfilePostsModeration/Detector.php';
function run($label,$s,$cases){$f=0;foreach($cases as $t=>$e){sort($e);$g=Detector::scan([$t],$s);sort($g);$ok=$g==$e;if(!$ok){$f++;echo "FAIL [$label] ".json_encode($g)." expected ".json_encode($e)." <- $t\n";}} echo "$label: ".count($cases)." cases, fail=$f\n"; $GLOBALS['failures'] += $f;}
$tr=['phone'=>1,'email'=>1,'social'=>1,'link'=>1,'words'=>Detector::parseWords("salak\naptal"),'tr'=>1,'en'=>0];
$both=$tr; $both["en"]=1; $both["words"]=Detector::parseWords("salak\naptal\nidiot");
$en=$tr; $en['tr']=0; $en['en']=1; $en['words']=Detector::parseWords("idiot");
$trCases=[
 'Merhaba, benimle iletişime geçebilirsiniz.'=>[],
 'beni ara 0532 123 45 67'=>['phone'],
 'numaram sıfır beş yüz otuz iki'=>[],
 'sıfır beş üç iki bir iki üç dört beş altı yedi'=>['phone'],
 '+90 (532) 123-45-67'=>['phone'],
 '5321234567'=>['phone'],
 '2023 yılında 15 kişi geldi, fiyat 1.250.000 TL'=>[],
 'mail: ali.veli@example.com'=>['email'],
 'ali veli nokta com değil, gmail üzerinden yaz'=>['email'],
 'ali (at) site (dot) com'=>['email'],
 'whatsapp tan yaz'=>['social'],
 'insta: @kullanici_adi'=>['social'],
 'wp den ulaş'=>['social'],
 'bir iki üç deneme'=>[],
 '[URL=https://ornek.com]tık[/URL]'=>['link'],
 'www.site.com adresine gir'=>['link'],
 'site com değil sitecom'=>[],
 'sen bir SALAKSIN'=>['word'],
 '[USER=5]FehmiDogru.js[/USER] selam'=>[],
 'İSTANBUL ışık'=>[],
 'lan fb-gs macını izledin mi penaltıyı vermediler ya'=>[],
 "fb'den transfer haberi"=>[],
 'tw de gördüm bunu'=>[],
 'dün dc açtık oyun oynadık'=>[],
 'oyun bitti wp ekip'=>[],
 'bip sesi geldi'=>[],
 "wp'den yaz"=>['social'],
 'wptan yazarsın'=>['social'],
 'ig: ali_veli'=>['social'],
 'dc den ekle beni'=>['social'],
 'dc nick ali'=>['social'],
 'bipten yaz'=>['social'],
 'bu akşam dc idmanı var'=>[],
];
$enCases=[
 'Hello, feel free to reply here.'=>[],
 'call me at 555-234-5678'=>['phone'],
 'text me (212) 555 0199'=>['phone'],
 'my number is five five five two three four five six seven eight'=>['phone'],
 'uk mobile 07700 900123'=>['phone'],
 '+44 7700 900123'=>['phone'],
 'we had 1500 members in 2024 and one admin'=>[],
 'order #12345 shipped'=>[],
 'mail me john.doe@example.org'=>['email'],
 'john at gmail dot com'=>['email'],
 'add me on ig'=>['social'],
 'dm me on snap'=>['social'],
 'my ig is cool_guy'=>['social'],
 'ig handle cool_guy'=>['social'],
 'the ig story was funny'=>[],
 'he lives in washington dc now'=>[],
 'i use wp for my blog'=>[],
 'add me on fb'=>['social'],
 'fb is down again'=>[],
 'join our discord server'=>['social'],
 'check www.example.com'=>['link'],
 'you are an IDIOT'=>['word'],
 'meet at noon'=>[],
];
run('TR-only', $tr, $trCases);
run('TR+EN on TR texts', $both, $trCases);
run('EN-only', $en, $enCases);
run('TR+EN on EN texts', $both, $enCases);

exit($GLOBALS['failures'] ? 1 : 0);
