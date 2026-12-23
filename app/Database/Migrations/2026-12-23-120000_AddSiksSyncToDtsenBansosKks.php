<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSiksSyncToDtsenBansosKks extends Migration
{
    public function up()
    {
        $fields = [];

        if (! $this->db->fieldExists('siks_sync_status', 'dtsen_bansos_kks')) {
            $fields['siks_sync_status'] = [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
                'default'    => null,
                'after'      => 'is_locked',
            ];
        }

        if (! $this->db->fieldExists('siks_synced_at', 'dtsen_bansos_kks')) {
            $fields['siks_synced_at'] = [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'siks_sync_status',
            ];
        }

        if (! $this->db->fieldExists('siks_sync_note', 'dtsen_bansos_kks')) {
            $fields['siks_sync_note'] = [
                'type'    => 'TEXT',
                'null'    => true,
                'default' => null,
                'after'   => 'siks_synced_at',
            ];
        }

        if (! empty($fields)) {
            $this->forge->addColumn('dtsen_bansos_kks', $fields);
        }
    }

    public function down()
    {
        foreach (['siks_sync_note', 'siks_synced_at', 'siks_sync_status'] as $col) {
            if ($this->db->fieldExists($col, 'dtsen_bansos_kks')) {
                $this->forge->dropColumn('dtsen_bansos_kks', $col);
            }
        }
    }
}
