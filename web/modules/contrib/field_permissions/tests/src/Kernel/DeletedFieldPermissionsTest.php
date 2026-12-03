<?php

declare(strict_types=1);

namespace Drupal\Tests\field_permissions\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that permissions of deleted fields are revoked from roles.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
final class DeletedFieldPermissionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'entity_test',
    'field',
    'field_permissions',
    'system',
    'user',
  ];

  /**
   * The custom permissions generated for a field named 'field_test'.
   */
  private const FIELD_PERMISSIONS = [
    'create field_test',
    'edit field_test',
    'edit own field_test',
    'view field_test',
    'view own field_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_rev');
    $this->installEntitySchema('user');
  }

  /**
   * Tests deleting a field with custom permissions.
   */
  public function testDeleteField(): void {
    $field_storage = $this->createCustomField('entity_test');
    $role = $this->createRoleWithPermissions();

    $field_storage->delete();

    $role = Role::load($role->id());
    $this->assertSame(['access user profiles'], $role->getPermissions());
  }

  /**
   * Tests deleting one of two field storages that share a field name.
   */
  public function testDeleteSharedFieldName(): void {
    $field_storage = $this->createCustomField('entity_test');
    $other_storage = $this->createCustomField('entity_test_rev');
    $role = $this->createRoleWithPermissions();

    // The remaining storage still provides the permissions.
    $field_storage->delete();
    $role = Role::load($role->id());
    foreach (self::FIELD_PERMISSIONS as $permission) {
      $this->assertTrue($role->hasPermission($permission), $permission);
    }

    $other_storage->delete();
    $role = Role::load($role->id());
    $this->assertSame(['access user profiles'], $role->getPermissions());
  }

  /**
   * Tests that roles are left alone when a field is deleted by a config import.
   */
  public function testDeleteFieldWhileSyncing(): void {
    $field_storage = $this->createCustomField('entity_test');
    $role = $this->createRoleWithPermissions();

    $field_storage->setSyncing(TRUE);
    $field_storage->delete();

    $stored = $this->container->get('config.storage')->read('user.role.' . $role->id());
    $this->assertSame(array_merge(['access user profiles'], self::FIELD_PERMISSIONS), $stored['permissions']);
  }

  /**
   * Tests that config overrides of roles are not saved when a field is deleted.
   */
  public function testDeleteFieldWithRoleOverride(): void {
    $field_storage = $this->createCustomField('entity_test');
    $role = $this->createRoleWithPermissions();
    $GLOBALS['config']['user.role.' . $role->id()]['permissions'][] = 'administer users';
    $this->container->get('entity_type.manager')->getStorage('user_role')->resetCache();

    $field_storage->delete();

    $stored = $this->container->get('config.storage')->read('user.role.' . $role->id());
    $this->assertSame(['access user profiles'], $stored['permissions']);
  }

  /**
   * Tests the post update that removes already orphaned permissions.
   */
  public function testPostUpdate(): void {
    $role = $this->createRoleWithPermissions(['access user profiles']);
    // Simulate permissions left behind by a field deleted before this fix,
    // bypassing the entity API, which would drop undefined permissions.
    $this->config('user.role.' . $role->id())
      ->set('permissions', array_merge(['access user profiles'], self::FIELD_PERMISSIONS))
      ->save();
    $this->container->get('entity_type.manager')->getStorage('user_role')->resetCache();

    require_once __DIR__ . '/../../../field_permissions.post_update.php';
    field_permissions_post_update_remove_deleted_field_permissions();

    $role = Role::load($role->id());
    $this->assertSame(['access user profiles'], $role->getPermissions());
  }

  /**
   * Creates a field named 'field_test' with custom permissions.
   */
  private function createCustomField(string $entity_type_id): FieldStorageConfigInterface {
    $field_storage = FieldStorageConfig::create([
      'entity_type' => $entity_type_id,
      'field_name' => 'field_test',
      'type' => 'string',
    ]);
    $field_storage->setThirdPartySetting('field_permissions', 'permission_type', 'custom');
    $field_storage->save();
    FieldConfig::create([
      'field_storage' => $field_storage,
      'bundle' => $entity_type_id,
    ])->save();
    return $field_storage;
  }

  /**
   * Creates a role granted all field permissions plus an unrelated one.
   */
  private function createRoleWithPermissions(?array $permissions = NULL): RoleInterface {
    $role = Role::create(['id' => 'test_role', 'label' => 'Test role']);
    foreach ($permissions ?? array_merge(['access user profiles'], self::FIELD_PERMISSIONS) as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
    return $role;
  }

}
