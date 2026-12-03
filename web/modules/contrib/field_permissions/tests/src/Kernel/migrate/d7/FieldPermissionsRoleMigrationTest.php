<?php

declare(strict_types=1);

namespace Drupal\Tests\field_permissions\Kernel\migrate\d7;

use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that D7 per-field role permissions survive the role migration.
 *
 * @group field_permissions
 * @group migrate_drupal_7
 */
#[Group('field_permissions')]
#[Group('migrate_drupal_7')]
#[RunTestsInSeparateProcesses]
final class FieldPermissionsRoleMigrationTest extends FieldPermissionsMigrateDrupal7TestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $schema = $this->sourceDatabase->schema();
    $schema->createTable('role', [
      'fields' => [
        'rid' => ['type' => 'serial', 'unsigned' => TRUE, 'not null' => TRUE],
        'name' => ['type' => 'varchar', 'length' => 64, 'not null' => TRUE, 'default' => ''],
        'weight' => ['type' => 'int', 'not null' => TRUE, 'default' => 0],
      ],
      'primary key' => ['rid'],
    ]);
    $schema->createTable('role_permission', [
      'fields' => [
        'rid' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => TRUE],
        'permission' => ['type' => 'varchar', 'length' => 128, 'not null' => TRUE, 'default' => ''],
        'module' => ['type' => 'varchar', 'length' => 255, 'not null' => TRUE, 'default' => ''],
      ],
      'primary key' => ['rid', 'permission'],
    ]);

    $this->sourceDatabase->insert('system')
      ->fields(['filename', 'name', 'type', 'owner', 'status', 'bootstrap', 'schema_version', 'weight', 'info'])
      ->values([
        'filename' => 'modules/user/user.module',
        'name' => 'user',
        'type' => 'module',
        'owner' => '',
        'status' => 1,
        'bootstrap' => 0,
        'schema_version' => 7018,
        'weight' => 0,
        'info' => serialize(['name' => 'User', 'version' => '7.82', 'core' => '7.x']),
      ])
      ->execute();
    $this->sourceDatabase->insert('role')
      ->fields(['rid', 'name', 'weight'])
      ->values(['rid' => 3, 'name' => 'editor', 'weight' => 2])
      ->execute();
    $insert = $this->sourceDatabase->insert('role_permission')
      ->fields(['rid', 'permission', 'module']);
    foreach (['view body', 'edit own body', 'create body', 'access content'] as $permission) {
      $insert->values([
        'rid' => 3,
        'permission' => $permission,
        'module' => $permission === 'access content' ? 'node' : 'field_permissions',
      ]);
    }
    $insert->execute();
  }

  /**
   * Tests that roles are migrated after fields and keep field permissions.
   */
  public function testRolePermissionsMigrated(): void {
    /** @var \Drupal\migrate\Plugin\MigrationPluginManagerInterface $manager */
    $manager = $this->container->get('plugin.manager.migration');
    $dependencies = $manager->createInstance('d7_user_role')->getMigrationDependencies();
    $this->assertContains('d7_field', $dependencies['optional']);

    // Order the full Drupal 7 upgrade the way the upgrade UI and Drush do.
    // Without the dependency the role migration sorts ahead of the field
    // migration, and the not-yet-existing field permissions are discarded.
    $order = array_keys($manager->buildDependencyMigration($manager->createInstancesByTag('Drupal 7'), []));
    $order = array_values(array_intersect($order, ['d7_field', 'd7_user_role']));
    $this->assertSame(['d7_field', 'd7_user_role'], $order);
    $this->executeMigrations($order);

    $role = Role::load('editor');
    $this->assertNotNull($role);
    foreach (['view body', 'edit own body', 'create body'] as $permission) {
      $this->assertTrue($role->hasPermission($permission), "Role has '$permission'.");
    }
  }

}
