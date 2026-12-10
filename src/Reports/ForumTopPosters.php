<?php

namespace FullscreenInteractive\SilverStripe\Forum\Reports;

use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\NumericField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\Queries\SQLSelect;
use SilverStripe\Reports\Report;
use SilverStripe\Security\Member;

/**
 * Lists the top posters for each month, so community managers can see who is
 * most active, who is rising and who is dropping off.
 *
 * Ranking month by month (rather than taking the all-time top posters) means
 * members whose activity changes sharply still show up.
 */
class ForumTopPosters extends Report
{
    /**
     * Default number of months to report on, counting the current month.
     */
    private static int $default_months = 12;

    /**
     * Default number of posters to list per month.
     */
    private static int $default_posters_per_month = 10;

    public function title()
    {
        return _t('Forum.FORUMTOPPOSTERS', 'Forum Top Posters by Month');
    }

    public function description()
    {
        return _t(
            'Forum.FORUMTOPPOSTERSDESCRIPTION',
            'The members who posted the most in each month.'
        );
    }

    public function parameterFields()
    {
        return FieldList::create(
            NumericField::create('Months', _t('Forum.REPORTMONTHS', 'Months'))
                ->setValue(static::config()->get('default_months')),
            NumericField::create('Limit', _t('Forum.REPORTPOSTERSPERMONTH', 'Posters per month'))
                ->setValue(static::config()->get('default_posters_per_month'))
        );
    }

    public function sourceRecords($params = [])
    {
        $months = max(1, (int) ($params['Months'] ?? 0) ?: static::config()->get('default_months'));
        $limit = max(1, (int) ($params['Limit'] ?? 0) ?: static::config()->get('default_posters_per_month'));

        $startOfMonth = strtotime(date('Y-m-01', DBDatetime::now()->getTimestamp()));
        $since = date('Y-m-d H:i:s', strtotime('-' . ($months - 1) . ' months', $startOfMonth));

        $query = SQLSelect::create()
            ->setFrom('"Post"')
            ->setSelect([
                'Month' => DB::get_conn()->formattedDatetimeClause('"Post"."Created"', '%Y-%m'),
                'AuthorID' => '"Post"."AuthorID"',
                'Posts' => 'COUNT(*)',
            ])
            ->addWhere(['"Post"."Created" >= ?' => $since])
            ->addWhere('"Post"."AuthorID" > 0')
            ->setGroupBy(['"Month"', '"Post"."AuthorID"'])
            ->setOrderBy(['"Month"' => 'DESC', '"Posts"' => 'DESC', '"Post"."AuthorID"' => 'ASC']);

        $rows = iterator_to_array($query->execute());
        $members = Member::get()
            ->filter('ID', array_unique(array_column($rows, 'AuthorID')) ?: [0])
            ->map('ID', 'Nickname')
            ->toArray();

        $output = ArrayList::create();
        $ranks = [];

        foreach ($rows as $row) {
            $month = $row['Month'];
            $ranks[$month] = ($ranks[$month] ?? 0) + 1;

            if ($ranks[$month] > $limit) {
                continue;
            }

            $output->push(ArrayData::create([
                'Month' => date('Y F', strtotime($month . '-01')),
                'Rank' => $ranks[$month],
                'MemberID' => (int) $row['AuthorID'],
                'Nickname' => $members[$row['AuthorID']] ?? _t('Forum.UNKNOWNMEMBER', 'Unknown member'),
                'Posts' => (int) $row['Posts'],
            ]));
        }

        return $output;
    }

    public function columns()
    {
        return [
            'Month' => _t('Forum.REPORTMONTH', 'Month'),
            'Rank' => _t('Forum.REPORTRANK', 'Rank'),
            'Nickname' => _t('Forum.REPORTMEMBER', 'Member'),
            'Posts' => _t('Forum.REPORTPOSTS', 'Posts'),
        ];
    }

    public function group()
    {
        return 'Forum Reports';
    }
}
