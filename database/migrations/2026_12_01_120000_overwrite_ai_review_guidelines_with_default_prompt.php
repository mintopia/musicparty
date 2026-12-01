<?php

use App\Mods\AiRequestReview\DecisionModelReviewer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string MOD = 'ai-request-review';

    public function up(): void
    {
        $modId = DB::table('mods')->where('code', self::MOD)->value('id');
        if ($modId === null) {
            return;
        }
        $settingId = DB::table('mod_settings')->where('mod_id', $modId)->where('code', 'guidelines')->value('id');
        if ($settingId === null) {
            return;
        }

        $stored = DB::table('party_mod_settings')->where('mod_setting_id', $settingId)->pluck('party_id');
        $enabled = DB::table('party_mods')->where('mod_id', $modId)->pluck('party_id');
        $value = serialize(DecisionModelReviewer::DEFAULT_GUIDELINES);
        foreach ($enabled->merge($stored)->unique() as $partyId) {
            $key = ['party_id' => $partyId, 'mod_setting_id' => $settingId];
            $row = DB::table('party_mod_settings')->where($key)->first();
            if ($row === null) {
                DB::table('party_mod_settings')->insert($key + ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);

                continue;
            }
            DB::table('party_mod_settings')->where('id', $row->id)->update(['value' => $value, 'updated_at' => now()]);
        }
    }
};
