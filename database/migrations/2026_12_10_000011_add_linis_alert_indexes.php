<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * FR-06: a unique alert_key guarantees one notification per alert condition,
 * period and recipient, even when the scheduler and the admin "Run checks"
 * button run at the same time. Partial index: ordinary notices have no alert_key.
 * Non-destructive: if legacy duplicates exist, a plain index is created instead
 * and no notification is removed.
 */
return new class extends Migration {
    protected $connection='mongodb';

    public function up():void
    {
        $db=DB::connection('mongodb')->getMongoDB();
        $notifications=$db->selectCollection('notifications');
        $duplicates=iterator_to_array($notifications->aggregate([
            ['$match'=>['alert_key'=>['$type'=>'string']]],
            ['$group'=>['_id'=>'$alert_key','n'=>['$sum'=>1]]],
            ['$match'=>['n'=>['$gt'=>1]]],
            ['$limit'=>1],
        ]));
        $notifications->createIndex(['alert_key'=>1],array_filter([
            'name'=>'alert_key_unique',
            'unique'=>$duplicates===[] ? true : null,
            'partialFilterExpression'=>['alert_key'=>['$type'=>'string']],
        ]));
        $db->selectCollection('reports')->createIndex(['current_status'=>1,'submitted_at'=>1],['name'=>'open_reports_by_age']);
    }

    public function down():void
    {
        // Indexes only; nothing to restore. Never drop collections holding citizen data.
    }
};
