<?php
declare(strict_types=1);
/** Does a completed run satisfy the requirement attached to a story chapter row? */
function fa_story_req_met(array $chapter, array $run): bool
{
    if (!empty($chapter['req_mode']) && $chapter['req_mode'] !== $run['mode']) { return false; }
    if (!empty($chapter['req_min_size']) && $run['size'] < (int)$chapter['req_min_size']) { return false; }
    if (!empty($chapter['req_min_difficulty']) && $run['difficulty'] < (int)$chapter['req_min_difficulty']) { return false; }
    return true;
}
