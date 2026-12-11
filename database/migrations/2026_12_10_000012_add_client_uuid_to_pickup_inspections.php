<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * NFR-01 / TC-09: offline pickup inspections carry a client-generated UUID.
 * The unique index makes sync idempotent: a retried or doubled upload can never
 * create a second record. Partial, so existing records without a UUID are unaffected.
 */
return new class extends Migration {
    protected $connection='mongodb';

    public function up():void
    {
        DB::connection('mongodb')->getMongoDB()->selectCollection('pickup_inspections')->createIndex(
            ['client_uuid'=>1],
            ['name'=>'client_uuid_unique','unique'=>true,'partialFilterExpression'=>['client_uuid'=>['$type'=>'string']]]
        );
    }

    public function down():void
    {
        // Index only; inspection records are always preserved.
    }
};
