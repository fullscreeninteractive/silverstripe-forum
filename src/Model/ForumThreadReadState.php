<?php

namespace FullscreenInteractive\SilverStripe\Forum\Model;

use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;

/**
 * Records when a member last read a thread, so threads (and forums) with
 * newer posts can be highlighted as unread.
 */
class ForumThreadReadState extends DataObject
{
    private static string $table_name = 'ForumThreadReadState';

    private static array $db = [
        'LastRead' => 'Datetime',
    ];

    private static array $has_one = [
        'Member' => Member::class,
        'Thread' => ForumThread::class,
    ];

    private static array $indexes = [
        'MemberThread' => [
            'type' => 'unique',
            'columns' => ['MemberID', 'ThreadID'],
        ],
    ];

    /**
     * Record that the member has read the given threads now.
     *
     * @param int[] $threadIDs
     */
    public static function markRead(Member $member, array $threadIDs): void
    {
        $now = DBDatetime::now()->Rfc2822();
        $existing = static::get()
            ->filter(['MemberID' => $member->ID, 'ThreadID' => $threadIDs ?: [0]])
            ->map('ThreadID', 'ID')
            ->toArray();

        foreach ($threadIDs as $threadID) {
            $state = isset($existing[$threadID])
                ? static::get()->byID($existing[$threadID])
                : static::create(['MemberID' => $member->ID, 'ThreadID' => $threadID]);

            $state->LastRead = $now;
            $state->write();
        }
    }
}
