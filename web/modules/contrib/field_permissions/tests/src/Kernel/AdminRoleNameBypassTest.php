<?php

namespace Drupal\Tests\field_permissions\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;

/**
 * Tests that administrative access is based on the is_admin role flag.
 *
 * A role whose machine name happens to be "administrator" must not bypass
 * field permissions unless it actually carries the is_admin flag, and a role
 * with any other name that does carry the flag must retain full access.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
class AdminRoleNameBypassTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'entity_test',
    'field_permissions',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installConfig(['filter']);
    // Burn uid 1 so test subjects are never the super user.
    User::create(['name' => 'uid1'])->save();

    $storage = FieldStorageConfig::create([
      'field_name' => 'test_field',
      'type' => 'text',
      'entity_type' => 'entity_test',
    ]);
    $storage->setThirdPartySetting('field_permissions', 'permission_type', 'custom');
    $storage->save();
    FieldConfig::create([
      'field_name' => 'test_field',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
  }

  /**
   * A role merely named "administrator" must not bypass custom permissions.
   */
  public function testRoleNamedAdministratorWithoutFlag(): void {
    Role::create(['id' => 'administrator', 'label' => 'Not really admin', 'permissions' => ['view test entity']])->save();
    $user = User::create(['name' => 'fake_admin', 'roles' => ['administrator']]);
    $user->save();
    $this->assertSame('2', $user->id(), 'Not uid 1.');

    $entity = EntityTest::create(['test_field' => ['value' => 'x', 'format' => 'plain_text']]);
    $entity->save();

    $service = $this->container->get('field_permissions.permissions_service');
    $def = $entity->getFieldDefinition('test_field');
    $this->assertFalse($service->getFieldAccess('view', $entity->get('test_field'), $user, $def));
    $this->assertFalse($service->getFieldAccess('edit', $entity->get('test_field'), $user, $def));
    $this->assertFalse($service->hasFieldViewAccessForEveryEntity($user, $def));
    $this->assertFalse($entity->get('test_field')->access('view', $user));
  }

  /**
   * A role with the is_admin flag retains access regardless of its name.
   */
  public function testFlaggedAdminRoleWithOtherName(): void {
    Role::create(['id' => 'site_owner', 'label' => 'Site owner', 'is_admin' => TRUE])->save();
    $user = User::create(['name' => 'real_admin', 'roles' => ['site_owner']]);
    $user->save();
    // Ensure we are not relying on uid 1 super-user behavior.
    $this->assertSame('2', $user->id());

    $entity = EntityTest::create(['test_field' => ['value' => 'x', 'format' => 'plain_text']]);
    $entity->save();

    $service = $this->container->get('field_permissions.permissions_service');
    $def = $entity->getFieldDefinition('test_field');
    $this->assertTrue($service->getFieldAccess('view', $entity->get('test_field'), $user, $def));
    $this->assertTrue($service->getFieldAccess('edit', $entity->get('test_field'), $user, $def));
    $this->assertTrue($service->hasFieldViewAccessForEveryEntity($user, $def));
    $this->assertTrue($entity->get('test_field')->access('view', $user));
  }

}
