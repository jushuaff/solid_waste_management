<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;

/**
 * Removes the installer placeholder zone "Sample Zone A" from dropdowns,
 * filters and the compliance dashboard. It is deleted only when no document in
 * any collection references it; otherwise it is deactivated (is_active=false),
 * so existing references stay valid.
 */
return new class extends Migration {
    protected $connection='mongodb';

    public function up():void
    {
        $db=DB::connection('mongodb')->getMongoDB();
        $zones=$db->selectCollection('zones');
        foreach($zones->find(['name'=>'Sample Zone A']) as $zone){
            $id=(string)$zone['_id'];
            $refs=['$or'=>[['zone_id'=>$id],['zone_id'=>new ObjectId($id)],['zone_ids'=>$id],['previous_zone_id'=>$id]]];
            $referenced=false;
            foreach($db->listCollectionNames() as $name){
                if($name==='zones' || str_starts_with($name,'system.'))continue;
                if($db->selectCollection($name)->countDocuments($refs,['limit'=>1])>0){$referenced=true;break;}
            }
            if($referenced){
                $zones->updateOne(['_id'=>$zone['_id']],['$set'=>['is_active'=>false,'updated_at'=>new \MongoDB\BSON\UTCDateTime()]]);
            }else{
                $zones->deleteOne(['_id'=>$zone['_id']]);
            }
        }
    }

    public function down():void
    {
        // Placeholder data is not restored.
    }
};
