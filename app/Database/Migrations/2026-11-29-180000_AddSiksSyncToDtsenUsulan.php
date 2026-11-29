<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSiksSyncToDtsenUsulan extends Migration
{
    public function up()
    {
        $fields = [];

        if (! $this->db->fieldExists('siks_sync_status', 'dtsen_usulan')) {
            $fields['siks_sync_status'] = [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
                'default'    => null,
                'after'      => 'status',
            ];
        }

        if (! $this->db->fieldExists('siks_synced_at', 'dtsen_usulan')) {
            $fields['siks_synced_at'] = [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'siks_sync_status',
            ];
        }

        if (! $this->db->fieldExists('siks_sync_note', 'dtsen_usulan')) {
            $fields['siks_sync_note'] = [
                'type'    => 'TEXT',
                'null'    => true,
                'default' => null,
                'after'   => 'siks_synced_at',
            ];
        }

        if (! $this->db->fieldExists('siks_desil_last', 'dtsen_usulan')) {
            $fields['siks_desil_last'] = [
                'type'       => 'TINYINT',
                'constraint' => 2,
                'null'       => true,
                'default'    => null,
                'after'      => 'siks_sync_note',
            ];
        }

        if (! empty($fields)) {
            $this->forge->addColumn('dtsen_usulan', $fields);
        }
    }

    public function down()
    {
        foreach (['siks_desil_last', 'siks_sync_note', 'siks_synced_at', 'siks_sync_status'] as $col) {
            if ($this->db->fieldExists($col, 'dtsen_usulan')) {
                $this->forge->dropColumn('dtsen_usulan', $col);
            }
        }
    }
}
