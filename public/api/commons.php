<?php
declare(strict_types=1);
require __DIR__.'/../../app/http.php';require __DIR__.'/../../app/commons.php';
sparksHeaders();ini_set('display_errors','0');
try{
    if($_SERVER['REQUEST_METHOD']!=='GET'){header('Allow: GET');throw new LittleSparks\Problem(405,'Use GET to read saved village life.');}
    $ids=LittleSparks\commonsResidentIds($_GET['ids']??null);
    $db=LittleSparks\connect((string)getenv('LITTLE_SPARKS_DB'));$db->exec('PRAGMA query_only=ON');$db->beginTransaction();
    $result=LittleSparks\commons($db,$ids);
    // Legacy exchanges and Director story threads are intentionally no longer public.
    // The meadow, saved homes, weather and bulletin board remain unchanged.
    $result['conversations']=[];$result['story_threads']=[];
    $db->commit();sparksReply($result);
}catch(LittleSparks\Problem $e){sparksReply(['error'=>$e->getMessage()],$e->status);}
catch(Throwable){sparksReply(['error'=>'Saved village life is resting. Please try again later.'],503);}
