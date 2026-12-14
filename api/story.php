<?php
declare(strict_types=1);
// GET  /api/story.php               -> chapter list, unlocked chapter, resume point
// GET  /api/story.php?chapter=N     -> chapter text (403 chapter_locked when N is not unlocked; progress unchanged)
// POST /api/story.php {chapter}     -> mark chapter N as the resume point (same 403 rule)
require_once __DIR__ . '/lib/services.php';
api_boot(['GET', 'POST']);
$u = require_user();
$uid = (int)$u['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = post_body();
    ok(svc_story_read($uid, req_int($in, 'chapter', 1, 99)));
}
if (isset($_GET['chapter'])) { ok(svc_story_chapter($uid, req_int($_GET, 'chapter', 1, 99))); }
ok(svc_story_list($uid));
