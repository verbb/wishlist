<?php
namespace verbb\wishlist\migrations;

use Craft;
use craft\db\Migration;
use craft\db\Query;
use craft\db\Table;

class m230510_000000_permissions_to_uid extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        // Wishlist 1.x stored list type permissions by list type ID. Wishlist 2.0.5 converted them to UIDs with a
        // migration of the same name, but sites that upgrade to 3.x from an earlier 2.x release never ran it. Sites that
        // already ran it skip this one, and UID-based names never match the pattern below.
        $listTypeUids = (new Query())
            ->select(['uid'])
            ->from(['{{%wishlist_listtypes}}'])
            ->indexBy('id')
            ->column();

        if (!$listTypeUids) {
            return true;
        }

        $permissions = (new Query())
            ->select(['name'])
            ->from([Table::USERPERMISSIONS])
            ->indexBy('id')
            ->column();

        foreach ($permissions as $id => $name) {
            $newName = $this->_convertPermission($name, $listTypeUids);

            if ($newName === null) {
                continue;
            }

            $existingId = array_search($newName, $permissions, true);

            if ($existingId === false) {
                $this->update(Table::USERPERMISSIONS, ['name' => $newName], ['id' => $id]);
                $permissions[$id] = $newName;

                continue;
            }

            // Permission names are unique, so when the UID-based permission already exists, move the old permission's
            // users and groups onto it before removing the old permission.
            foreach ([Table::USERPERMISSIONS_USERS => 'userId', Table::USERPERMISSIONS_USERGROUPS => 'groupId'] as $table => $column) {
                $grantedIds = (new Query())
                    ->select([$column])
                    ->from([$table])
                    ->where(['permissionId' => $existingId])
                    ->column();

                $this->update($table, ['permissionId' => $existingId], [
                    'and',
                    ['permissionId' => $id],
                    ['not', [$column => $grantedIds]],
                ]);
            }

            $this->delete(Table::USERPERMISSIONS, ['id' => $id]);
            unset($permissions[$id]);
        }

        // User group permissions are also stored in the project config. Only update it once, so environments that
        // receive the change through their project config files don't write it again.
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.wishlist.schemaVersion', true);

        if (version_compare($schemaVersion, '1.1.4', '<')) {
            foreach ($projectConfig->get('users.groups') ?? [] as $groupUid => $group) {
                $groupPermissions = $group['permissions'] ?? [];
                $changed = false;

                foreach ($groupPermissions as $key => $name) {
                    $newName = $this->_convertPermission($name, $listTypeUids);

                    if ($newName !== null) {
                        $groupPermissions[$key] = $newName;
                        $changed = true;
                    }
                }

                if ($changed) {
                    $projectConfig->set("users.groups.$groupUid.permissions", array_values(array_unique($groupPermissions)), 'Convert Wishlist list type permissions to UIDs');
                }
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m230510_000000_permissions_to_uid cannot be reverted.\n";

        return false;
    }


    // Private Methods
    // =========================================================================

    private function _convertPermission(string $name, array $listTypeUids): ?string
    {
        if (!preg_match('/^(wishlist-managelisttype:)(\d+)$/i', $name, $matches)) {
            return null;
        }

        $uid = $listTypeUids[$matches[2]] ?? null;

        if (!$uid) {
            return null;
        }

        return strtolower($matches[1]) . $uid;
    }
}
