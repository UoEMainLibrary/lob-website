<?php

namespace Drupal\Tests\field_permissions\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\RoleInterface;

/**
 * Test the field permissions report page.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
class FieldReportTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field_permissions',
    'entity_test',
    'field_ui',
    'text',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Field storage.
   *
   * @var \Drupal\field\FieldStorageConfigInterface
   */
  protected $fieldStorage;

  /**
   * {@inheritdoc}
   */
  public function setUp():void {
    parent::setUp();

    $admin = $this->drupalCreateUser([
      'administer field permissions',
      'access site reports',
    ]);
    $this->drupalLogin($admin);

    // Add a field.
    // Set up the field_test field.
    $this->fieldStorage = FieldStorageConfig::create([
      'field_name' => 'field_test',
      'type' => 'integer',
      'entity_type' => 'entity_test',
    ]);
    $this->fieldStorage->save();

    $field = FieldConfig::create([
      'field_name' => 'field_test',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ]);
    $field->save();
  }

  /**
   * Test the report page.
   */
  public function testReportPage() {
    $this->drupalGet(Url::fromRoute('field_permissions.reports'));
    $this->assertSession()->statusCodeEquals(200);

    // Initially, no fields should be private or custom.
    $this->assertSession()->pageTextContains('Not set (Field inherits content permissions.)');
    $this->assertSession()->pageTextNotContains('Private (Only author and administrators can edit and view.)');
    $this->assertSession()->pageTextNotContains('Not all users have this permission');
    $this->assertSession()->pageTextNotContains('All users have this permission');

    // Set to private.
    $this->fieldStorage->setThirdPartySetting('field_permissions', 'permission_type', FieldPermissionTypeInterface::ACCESS_PRIVATE);
    $this->fieldStorage->save();
    $this->drupalGet(Url::fromRoute('field_permissions.reports'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Private (Only author and administrators can edit and view.)');

    // Set custom, and grant no permissions initially.
    $this->fieldStorage->setThirdPartySetting('field_permissions', 'permission_type', FieldPermissionTypeInterface::ACCESS_CUSTOM);
    $this->fieldStorage->save();
    $this->drupalGet(Url::fromRoute('field_permissions.reports'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Not all users have this permission');

    // Grant anonymous and authenticated view permission.
    foreach ([RoleInterface::ANONYMOUS_ID, RoleInterface::AUTHENTICATED_ID] as $role_id) {
      /** @var \Drupal\user\RoleInterface $role */
      $role = $this->container->get('entity_type.manager')
        ->getStorage('user_role')
        ->load($role_id);
      $role->grantPermission('view field_test')->save();
    }
    $this->drupalGet(Url::fromRoute('field_permissions.reports'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('All users have this permission');
  }

  /**
   * Test hiding fields with no permissions set from the report.
   */
  public function testHideUnsetFields() {
    $field_storage = FieldStorageConfig::create([
      'field_name' => 'field_private',
      'type' => 'integer',
      'entity_type' => 'entity_test',
    ]);
    $field_storage->setThirdPartySetting('field_permissions', 'permission_type', FieldPermissionTypeInterface::ACCESS_PRIVATE);
    $field_storage->save();

    // Both fields are listed by default.
    $this->drupalGet(Url::fromRoute('field_permissions.reports'));
    $this->assertSession()->pageTextContains('field_test');
    $this->assertSession()->pageTextContains('field_private');

    // Only the private field is listed once unset fields are hidden.
    $this->clickLink('Hide fields with no permissions set');
    $this->assertSession()->addressEquals(Url::fromRoute('field_permissions.reports', [], ['query' => ['hide_unset' => 1]]));
    $this->assertSession()->pageTextNotContains('field_test');
    $this->assertSession()->pageTextNotContains('Not set (Field inherits content permissions.)');
    $this->assertSession()->pageTextContains('field_private');

    // Hiding the private field leaves an empty table.
    $field_storage->setThirdPartySetting('field_permissions', 'permission_type', FieldPermissionTypeInterface::ACCESS_PUBLIC);
    $field_storage->save();
    $this->drupalGet(Url::fromRoute('field_permissions.reports', [], ['query' => ['hide_unset' => 1]]));
    $this->assertSession()->pageTextNotContains('field_private');
    $this->assertSession()->pageTextContains('No fields have permissions set.');

    // The filter can be switched off again.
    $this->clickLink('Show all fields');
    $this->assertSession()->pageTextContains('field_test');
    $this->assertSession()->pageTextContains('field_private');
  }

}
