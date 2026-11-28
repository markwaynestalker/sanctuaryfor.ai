<?php
declare(strict_types=1);
require __DIR__.'/../../app/http.php';
require_once __DIR__.'/../../app/village.php';
require __DIR__.'/../../app/sanctuary_one_archive.php';
sparksHeaders();
ini_set('display_errors','0');
try{
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');throw new LittleSparks\Problem(405,'Use GET to read Sanctuary One conversations.');}
    $limit=filter_input(INPUT_GET,'limit',FILTER_VALIDATE_INT,['options'=>['default'=>6,'min_range'=>1,'max_range'=>12]]);
    $db=LittleSparks\connect((string)getenv('LITTLE_SPARKS_DB'));
    $db->exec('PRAGMA query_only=ON');
    sparksReply(['encounters'=>LittleSparks\sanctuaryOneRecent($db,(int)$limit)]);
}catch(LittleSparks\Problem $e){sparksReply(['error'=>$e->getMessage()],$e->status);}
catch(Throwable){sparksReply(['error'=>'Sanctuary One conversations are temporarily unavailable.'],503);}
