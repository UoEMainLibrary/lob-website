<?php

declare(strict_types=1);

namespace Drupal\Tests\field_permissions\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests fields that share a field name across entity types.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
final class SharedFieldNameTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field_permissions',
    'field_ui',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The role holding the custom field permissions.
   *
   * @var \Drupal\user\RoleInterface
   */
  protected $role;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article']);
    foreach (['node' => 'article', 'user' => 'user'] as $entity_type_id => $bundle) {
      $field_storage = FieldStorageConfig::create([
        'field_name' => 'field_shared',
        'entity_type' => $entity_type_id,
        'type' => 'string',
      ]);
      $field_storage->setThirdPartySetting('field_permissions', 'permission_type', FieldPermissionTypeInterface::ACCESS_CUSTOM);
      $field_storage->save();
      FieldConfig::create([
        'field_storage' => $field_storage,
        'bundle' => $bundle,
      ])->save();
    }

    $this->role = Role::load($this->drupalCreateRole([
      'view field_shared',
      'edit field_shared',
    ]));

    $this->drupalLogin($this->drupalCreateUser([
      'administer field permissions',
      'administer content types',
      'administer node fields',
      'administer user fields',
      'administer account settings',
    ]));
  }

  /**
   * Tests the field form warns that permissions are shared.
   */
  public function testSharedWarning(): void {
    $this->drupalGet('/admin/structure/types/manage/article/fields/node.article.field_shared');
    $this->assertSession()->pageTextContains('Custom permissions are also shared with the field_shared field on: User.');

    $this->drupalGet('/admin/config/people/accounts/fields/user.user.field_shared');
    $this->assertSession()->pageTextContains('Custom permissions are also shared with the field_shared field on: Content.');
  }

  /**
   * Tests leaving custom permissions keeps the other field's grants.
   */
  public function testSwitchingAwayKeepsSharedGrants(): void {
    // Switching the user field away from custom permissions must not revoke
    // the permissions the node field still uses.
    $this->drupalGet('/admin/config/people/accounts/fields/user.user.field_shared');
    $this->submitForm(['type' => FieldPermissionTypeInterface::ACCESS_PRIVATE], 'Save');
    $this->assertSession()->statusMessageContains('Saved', 'status');
    $this->assertRolePermissions(['edit field_shared', 'view field_shared']);

    // Once no field uses them any more, they are revoked as before.
    $this->drupalGet('/admin/structure/types/manage/article/fields/node.article.field_shared');
    $this->submitForm(['type' => FieldPermissionTypeInterface::ACCESS_PUBLIC], 'Save');
    $this->assertSession()->statusMessageContains('Saved', 'status');
    $this->assertRolePermissions([]);
  }

  /**
   * Asserts the field permissions the test role holds.
   *
   * @param string[] $expected
   *   The expected field_shared permissions, sorted.
   */
  protected function assertRolePermissions(array $expected): void {
    $role_storage = \Drupal::entityTypeManager()->getStorage('user_role');
    $role_storage->resetCache();
    $permissions = $role_storage->load($this->role->id())->getPermissions();
    $field_permissions = array_values(array_filter($permissions, fn ($permission) => str_ends_with($permission, ' field_shared')));
    $this->assertSame($expected, $field_permissions);
  }

}
