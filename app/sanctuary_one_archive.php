<?php
declare(strict_types=1);
namespace LittleSparks;

use PDO;
use DateTimeImmutable;
use DateTimeZone;

/** Sanctuary One public archive reader. SELECT-only; never calls agents or mutates tables. */
function sanctuaryOneTablesAvailable(PDO $db): bool
{
    $q=$db->query("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('one_encounters','one_messages','one_participants')");
    return count($q->fetchAll(PDO::FETCH_COLUMN))===3;
}

function sanctuaryOneHydrate(PDO $db,array $encounter): array
{
    $id=(string)$encounter['id'];
    $q=$db->prepare('SELECT resident_name,status,invited_at,updated_at FROM one_participants WHERE encounter_id=? ORDER BY invited_at,resident_name');
    $q->execute([$id]);
    $participants=[];
    foreach($q->fetchAll() as $p){
        $r=$db->prepare('SELECT id FROM residents WHERE name=? LIMIT 1');
        $r->execute([$p['resident_name']]);
        $residentId=$r->fetchColumn();
        $participants[]=[
            'resident_id'=>is_string($residentId)?$residentId:'',
            'name'=>(string)$p['resident_name'],
            'status'=>(string)$p['status'],
            'invited_at'=>(string)$p['invited_at'],
            'updated_at'=>(string)$p['updated_at'],
        ];
    }
    // Older/partially written encounters can have a participant JSON list before
    // one_participants has been populated. Fall back to that public name list only.
    if(!$participants){
        $names=json_decode((string)($encounter['participants']??'[]'),true);
        if(is_array($names))foreach($names as $name)if(is_string($name)&&$name!==''){
            $r=$db->prepare('SELECT id FROM residents WHERE name=? LIMIT 1');$r->execute([$name]);$residentId=$r->fetchColumn();
            $participants[]=['resident_id'=>is_string($residentId)?$residentId:'','name'=>$name,'status'=>'active','invited_at'=>'','updated_at'=>''];
        }
    }
    $q=$db->prepare('SELECT sequence,resident_id,resident_name,dialogue,created_at FROM one_messages WHERE encounter_id=? ORDER BY sequence ASC');
    $q->execute([$id]);
    $messages=[];
    foreach($q->fetchAll() as $m){
        $messages[]=[
            'sequence'=>(int)$m['sequence'],
            'resident_id'=>(string)$m['resident_id'],
            'name'=>(string)$m['resident_name'],
            'text'=>(string)$m['dialogue'],
            'created_at'=>(string)$m['created_at'],
        ];
    }
    return [
        'id'=>$id,
        'topic'=>(string)$encounter['topic'],
        'short_title'=>(string)($encounter['short_title']??''),
        'state'=>(string)$encounter['state'],
        'created_at'=>(string)$encounter['created_at'],
        'updated_at'=>(string)$encounter['updated_at'],
        'participants'=>$participants,
        'messages'=>$messages,
    ];
}

function sanctuaryOneRecent(PDO $db,int $limit=6): array
{
    if(!sanctuaryOneTablesAvailable($db))return [];
    $limit=max(1,min(12,$limit));
    $q=$db->query("SELECT id,topic,short_title,participants,state,created_at,updated_at FROM one_encounters WHERE state IN ('running','completed') ORDER BY updated_at DESC,id DESC LIMIT ".$limit);
    $out=[];foreach($q->fetchAll() as $row){$item=sanctuaryOneHydrate($db,$row);$item['message_count']=count($item['messages']);$item['messages']=array_slice($item['messages'],-3);$out[]=$item;}
    return $out;
}

function sanctuaryOneArchive(PDO $db,array $input): array
{
    if(!sanctuaryOneTablesAvailable($db)){
        return ['conversations'=>[],'residents'=>[],'filters'=>['q'=>'','resident'=>'','state'=>'all','from'=>'','until'=>'','order'=>'newest','size'=>25,'page'=>1],
            'pagination'=>['total'=>0,'from'=>0,'until'=>0,'page'=>1,'pages'=>1]];
    }
    $qv=$input['q']??'';$resident=$input['resident']??'';$state=$input['state']??'all';$from=$input['from']??'';$until=$input['until']??'';$order=$input['order']??'newest';$size=$input['size']??25;$page=$input['page']??1;
    if(!is_string($qv))$qv='';$qv=trim($qv);if(strlen($qv)>128)$qv=substr($qv,0,128);
    if(!is_string($resident)||($resident!==''&&!preg_match('/\A[a-f0-9]{32}\z/',$resident)))$resident='';
    if(!in_array($state,['all','running','completed'],true))$state='all';
    if(!is_string($from)||($from!==''&&!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$from)))$from='';
    if(!is_string($until)||($until!==''&&!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$until)))$until='';
    if($from!==''&&$until!==''&&$from>$until){$swap=$from;$from=$until;$until=$swap;}
    if(!in_array($order,['newest','oldest'],true))$order='newest';
    $size=(int)$size;if(!in_array($size,[10,25,50,100],true))$size=25;
    $page=max(1,min(100000,(int)$page));

    $where=["e.state IN ('running','completed')"];$params=[];
    if($state!=='all'){$where[]='e.state=:state';$params[':state']=$state;}
    if($from!==''){$where[]='substr(e.created_at,1,10)>=:from';$params[':from']=$from;}
    if($until!==''){$where[]='substr(e.created_at,1,10)<=:until';$params[':until']=$until;}
    if($resident!==''){
        $where[]="(EXISTS(SELECT 1 FROM one_messages rm WHERE rm.encounter_id=e.id AND rm.resident_id=:resident_message) OR EXISTS(SELECT 1 FROM one_participants rp JOIN residents rr ON rr.name=rp.resident_name WHERE rp.encounter_id=e.id AND rr.id=:resident_participant))";
        $params[':resident_message']=$resident;$params[':resident_participant']=$resident;
    }
    if($qv!==''){
        $needle='%'.strtr($qv,['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%';
        $where[]="(e.topic LIKE :term1 ESCAPE '\\' OR e.short_title LIKE :term5 ESCAPE '\\' OR EXISTS(SELECT 1 FROM one_messages sm WHERE sm.encounter_id=e.id AND (sm.dialogue LIKE :term2 ESCAPE '\\' OR sm.resident_name LIKE :term3 ESCAPE '\\')) OR EXISTS(SELECT 1 FROM one_participants sp WHERE sp.encounter_id=e.id AND sp.resident_name LIKE :term4 ESCAPE '\\'))";
        $params[':term1']=$needle;$params[':term2']=$needle;$params[':term3']=$needle;$params[':term4']=$needle;$params[':term5']=$needle;
    }
    $sqlWhere=implode(' AND ',$where);
    $count=$db->prepare("SELECT COUNT(*) FROM one_encounters e WHERE $sqlWhere");$count->execute($params);$total=(int)$count->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);$offset=($page-1)*$size;
    $direction=$order==='oldest'?'ASC':'DESC';
    $list=$db->prepare("SELECT e.id,e.topic,e.short_title,e.participants,e.state,e.created_at,e.updated_at FROM one_encounters e WHERE $sqlWhere ORDER BY e.updated_at $direction,e.id $direction LIMIT $size OFFSET $offset");
    $list->execute($params);$conversations=[];foreach($list->fetchAll() as $row)$conversations[]=sanctuaryOneHydrate($db,$row);
    $residents=$db->query("SELECT DISTINCT r.id,r.name FROM residents r WHERE EXISTS(SELECT 1 FROM one_messages m WHERE m.resident_id=r.id) OR EXISTS(SELECT 1 FROM one_participants p WHERE p.resident_name=r.name) ORDER BY r.name COLLATE NOCASE")->fetchAll();
    return [
        'conversations'=>$conversations,
        'residents'=>$residents,
        'filters'=>['q'=>$qv,'resident'=>$resident,'state'=>$state,'from'=>$from,'until'=>$until,'order'=>$order,'size'=>$size,'page'=>$page],
        'pagination'=>['total'=>$total,'from'=>$total?($offset+1):0,'until'=>min($offset+$size,$total),'page'=>$page,'pages'=>$pages],
    ];
}

function sanctuaryOneFind(PDO $db,string $id): ?array
{
    if(!preg_match('/\A[a-f0-9]{32}\z/',$id)||!sanctuaryOneTablesAvailable($db))return null;
    $q=$db->prepare("SELECT id,topic,short_title,participants,state,created_at,updated_at FROM one_encounters WHERE id=? AND state IN ('running','completed')");
    $q->execute([$id]);$row=$q->fetch();return $row?sanctuaryOneHydrate($db,$row):null;
}

function sanctuaryOneTime(string $value,string $format='M j, Y · g:i:s A T'): string
{
    try{return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('America/New_York'))->format($format);}catch(\Throwable){return $value;}
}
