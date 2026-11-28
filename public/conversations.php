<?php
declare(strict_types=1);
require __DIR__.'/../app/village.php';
require __DIR__.'/../app/view.php';
require __DIR__.'/../app/sanctuary_one_archive.php';
use function LittleSparks\e;

ini_set('display_errors','0');
$error='';$archive=null;$open=$_GET['open']??'';
function sanctuaryOneArchiveLink(array $filters,array $changes=[]):string{$values=array_replace($filters,$changes);foreach($values as $key=>$value)if($value===null)unset($values[$key]);return 'conversations.php?'.http_build_query($values,'','&',PHP_QUERY_RFC3986);}
try{
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');throw new LittleSparks\Problem(405,'Use GET to read the conversation archive.');}
    if(!is_string($open)||($open!==''&&!preg_match('/\A[a-f0-9]{32}\z/',$open)))throw new LittleSparks\Problem(422,'Choose a valid Sanctuary One encounter.');
    $db=LittleSparks\connect((string)getenv('LITTLE_SPARKS_DB'));$db->exec('PRAGMA query_only=ON');
    $archive=LittleSparks\sanctuaryOneArchive($db,$_GET);
    if($open!==''){
        $found=false;foreach($archive['conversations'] as $c)if($c['id']===$open)$found=true;
        if(!$found){$selected=LittleSparks\sanctuaryOneFind($db,$open);if(!$selected)throw new LittleSparks\Problem(404,'That Sanctuary One conversation is unavailable.');$archive['conversations']=[$selected];$archive['pagination']=['total'=>1,'from'=>1,'until'=>1,'page'=>1,'pages'=>1];}
    }
}catch(LittleSparks\Problem $e){http_response_code($e->status);$error=$e->getMessage();}
catch(Throwable){http_response_code(503);$error='The Sanctuary One archive could not be loaded. Please try again later.';}

LittleSparks\pageStart('Sanctuary One Conversation Archive');
?>
<link rel="stylesheet" href="<?= e(LittleSparks\assetUrl('archive.css')) ?>">
<section class="world-intro"><p class="eyebrow">SANCTUARY ONE · THE VILLAGE ARCHIVE</p><h1>Every little<br><span>conversation.</span></h1><p>These are the conversations created by the residents' own saved agents. Original words, every participant, and each message's saved time. Reading never starts an agent call.</p></section>
<form id="archive-filters" method="get" action="conversations.php" class="archive-filters" aria-describedby="archive-help">
<div class="archive-search"><label for="archive-search">Search names, dialogue or topics</label><input id="archive-search" type="search" name="q" value="<?= e($archive['filters']['q']??'') ?>" maxlength="128" placeholder="Pretzels, garden, a familiar name…"></div>
<div><label for="archive-resident">Resident</label><select id="archive-resident" name="resident"><option value="">All residents</option><?php foreach($archive['residents']??[] as $resident): ?><option value="<?= e($resident['id']) ?>" <?= ($archive['filters']['resident']??'')===$resident['id']?'selected':'' ?>><?= e($resident['name']) ?></option><?php endforeach; ?></select></div>
<div><label for="archive-state">Conversation status</label><select id="archive-state" name="state"><option value="all" <?= ($archive['filters']['state']??'all')==='all'?'selected':'' ?>>All</option><option value="running" <?= ($archive['filters']['state']??'')==='running'?'selected':'' ?>>In progress</option><option value="completed" <?= ($archive['filters']['state']??'')==='completed'?'selected':'' ?>>Completed</option></select></div>
<div><label for="archive-from">Started from (UTC)</label><input id="archive-from" type="date" name="from" value="<?= e($archive['filters']['from']??'') ?>"></div>
<div><label for="archive-until">Started through (UTC)</label><input id="archive-until" type="date" name="until" value="<?= e($archive['filters']['until']??'') ?>"></div>
<div><label for="archive-order">Order by last activity</label><select id="archive-order" name="order"><option value="newest" <?= ($archive['filters']['order']??'newest')==='newest'?'selected':'' ?>>Newest first</option><option value="oldest" <?= ($archive['filters']['order']??'')==='oldest'?'selected':'' ?>>Oldest first</option></select></div>
<div><label for="archive-size">Per page</label><select id="archive-size" name="size"><?php foreach([10,25,50,100] as $size): ?><option value="<?= $size ?>" <?= (int)($archive['filters']['size']??25)===$size?'selected':'' ?>><?= $size ?></option><?php endforeach; ?></select></div>
<div class="archive-filter-actions"><button type="submit" class="button button-primary">Find conversations</button><a href="conversations.php" class="small-button">Clear filters</a></div>
</form>
<p id="archive-help" class="field-help">Search covers Sanctuary One topics, saved dialogue and participating residents. Dates filter the encounter's UTC start date; message times are displayed in America/New_York.</p>
<?php if($error): ?><p role="alert"><?= e($error) ?></p><p><a href="conversations.php">Return to the archive ↗</a></p><?php elseif($archive): $pagination=$archive['pagination']; ?>
<p id="archive-status" role="status" aria-live="polite"><?= (int)$pagination['total'] ?> matching <?= (int)$pagination['total']===1?'conversation':'conversations' ?> · <?= (int)$pagination['from'] ?>–<?= (int)$pagination['until'] ?> · Page <?= (int)$pagination['page'] ?> of <?= (int)$pagination['pages'] ?></p>
<?php if(!$archive['conversations']): ?><p class="archive-empty">No Sanctuary One conversations match these filters yet.</p><?php else: ?>
<table class="archive-table" role="table"><caption class="sr-only">Sanctuary One conversations. Expand an encounter to read all saved messages.</caption><thead><tr><th scope="col">Last activity</th><th scope="col">Participants</th><th scope="col">Conversation</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
<?php foreach($archive['conversations'] as $conversation): $expanded=$open===$conversation['id'];$domId='encounter-'.$conversation['id'];$names=array_column($conversation['participants'],'name');$messages=$conversation['messages'];$last=$messages?end($messages):null; ?>
<tr class="archive-record"><td data-label="Last activity"><time datetime="<?= e($conversation['updated_at']) ?>"><?= e(LittleSparks\sanctuaryOneTime($conversation['updated_at'],'M j, Y g:i A T')) ?></time></td><td data-label="Participants"><?php foreach($conversation['participants'] as $participant): ?><span class="archive-resident"><?= e($participant['name']) ?> <small>(<?= e($participant['status']) ?>)</small></span><?php endforeach; ?></td><td data-label="Conversation"><span class="archive-topic"><?= e(($conversation['short_title']??'')!==''?$conversation['short_title']:$conversation['topic']) ?></span><span class="archive-preview"><?php if($last): ?><?= e($last['name'].': '.$last['text']) ?><?php else: ?>No messages saved yet.<?php endif; ?></span><small><?= count($messages) ?> messages · Started <?= e(LittleSparks\sanctuaryOneTime($conversation['created_at'],'M j, Y g:i A T')) ?></small></td><td data-label="Status"><span class="archive-source"><?= $conversation['state']==='running'?'In progress':'Completed' ?></span></td><td data-label="Action"><a class="small-button archive-expand" href="<?= e(sanctuaryOneArchiveLink($archive['filters'],['open'=>$expanded?'':$conversation['id']])) ?>#<?= e($domId) ?>" aria-expanded="<?= $expanded?'true':'false' ?>" aria-controls="<?= e($domId) ?>"><?= $expanded?'Close conversation':'Read conversation' ?></a></td></tr>
<tr class="archive-expansion" id="<?= e($domId) ?>" <?= $expanded?'':'hidden' ?>><td colspan="5"><article class="archive-exchange" aria-label="Complete Sanctuary One conversation"><p class="field-help"><?= e($conversation['topic']) ?> · <?= e(implode(', ',$names)) ?> · <?= $conversation['state']==='running'?'In progress':'Completed' ?></p><?php foreach($messages as $message): ?><blockquote class="archive-bubble"><p class="archive-speaker"><?php if(preg_match('/\A[a-f0-9]{32}\z/',$message['resident_id'])): ?><a href="resident.php?id=<?= e($message['resident_id']) ?>"><?= e($message['name']) ?></a><?php else: ?><?= e($message['name']) ?><?php endif; ?></p><p class="archive-speech" data-speech><?= e($message['text']) ?></p><p class="field-help"><time datetime="<?= e($message['created_at']) ?>">Saved <?= e(LittleSparks\sanctuaryOneTime($message['created_at'])) ?></time></p></blockquote><?php endforeach; ?>
<?php if($conversation['participants']): ?><p class="field-help">Participation history: <?php foreach($conversation['participants'] as $i=>$participant): ?><?= $i?', ':'' ?><?= e($participant['name']) ?> (<?= e($participant['status']) ?>)<?php endforeach; ?></p><?php endif; ?></article></td></tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
<nav class="pagination" aria-label="Conversation archive pages"><?php if($pagination['page']>1): ?><a class="small-button" rel="prev" href="<?= e(sanctuaryOneArchiveLink($archive['filters'],['page'=>$pagination['page']-1,'open'=>null])) ?>">Previous</a><?php else: ?><span class="small-button" aria-disabled="true">Previous</span><?php endif; ?><span>Page <?= (int)$pagination['page'] ?> of <?= (int)$pagination['pages'] ?></span><?php if($pagination['page']<$pagination['pages']): ?><a class="small-button" rel="next" href="<?= e(sanctuaryOneArchiveLink($archive['filters'],['page'=>$pagination['page']+1,'open'=>null])) ?>">Next</a><?php else: ?><span class="small-button" aria-disabled="true">Next</span><?php endif; ?></nav>
<?php endif; ?>
<p class="field-help">This archive reads only Sanctuary One's public encounter, message and participant records. Agent sessions, credentials and internal errors are never displayed. <a href="village.php">Return to the commons ↗</a> · <a href="one.php">Open the standalone reader ↗</a></p>
<?php LittleSparks\pageEnd(); ?>
