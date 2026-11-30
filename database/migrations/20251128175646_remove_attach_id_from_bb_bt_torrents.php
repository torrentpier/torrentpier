<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class RemoveAttachIdFromBbBtTorrents extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('bb_bt_torrents')) {
            return;
        }

        $table = $this->table('bb_bt_torrents');

        if ($table->hasColumn('attach_id')) {
            if ($table->hasIndex('attach_id')) {
                $table->removeIndex(['attach_id'])->update();
            }
            $table->removeColumn('attach_id')->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('bb_bt_torrents')) {
            return;
        }

        $table = $this->table('bb_bt_torrents');

        if (!$table->hasColumn('attach_id')) {
            $table->addColumn('attach_id', 'integer', [
                'signed' => false,
                'default' => 0,
                'after' => 'topic_id',
            ])->update();
        }
    }
}
