<?php

namespace Drupal\Tests\field_permissions\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\node\Functional\NodeTestBase;

/**
 * Tests the field config edit form.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
class FieldPermissionsFieldConfigEditFormTest extends NodeTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field_permissions_test',
    'field_permissions',
    'node',
    'datetime',
    'field_ui',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that plugins can opt-out for a given field.
   *
   * @covers \Drupal\field_permissions\Plugin\FieldPermissionType\Base::appliesToField
   */
  public function testAppliesToField(): void {
    $assert = $this->assertSession();

    $this->drupalLogin($this->createUser([
      'administer field permissions',
      'bypass node access',
      'administer content types',
      'administer node fields',
    ]));
    $this->drupalGet('/admin/structure/types/manage/page/fields/node.page.body');

    // All plugins are exposed on the field config edit form.
    $assert->pageTextContains('Field visibility and permissions');
    $assert->fieldExists('Not set');
    $assert->fieldExists('Private');
    $assert->fieldExists('Test type');
    $assert->fieldExists('Custom permissions');

    // Allow 'test_access' plugin to opt-out.
    \Drupal::state()->set('field_permissions_test.applies_to_field', FALSE);
    $this->getSession()->reload();

    // Check that 'test_access' is not exposed anymore on the form.
    $assert->fieldExists('Not set');
    $assert->fieldExists('Private');
    $assert->fieldNotExists('Test type');
    $assert->fieldExists('Custom permissions');
  }

  /**
   * Tests that config overrides on roles are not saved by the form.
   *
   * @covers \Drupal\field_permissions\Plugin\FieldPermissionType\CustomAccess::buildAdminForm
   * @covers \Drupal\field_permissions\Plugin\FieldPermissionType\CustomAccess::submitAdminForm
   */
  public function testConfigOverridesNotSaved(): void {
    $assert = $this->assertSession();
    $rid = $this->drupalCreateRole([], 'editor');
    $path = '/admin/structure/types/manage/page/fields/node.page.body';

    $this->drupalLogin($this->createUser([
      'administer field permissions',
      'bypass node access',
      'administer content types',
      'administer node fields',
    ]));
    $this->drupalGet($path);
    $this->submitForm([
      'type' => 'custom',
      "permissions[create body][$rid]" => TRUE,
    ], 'Save settings');

    // Override the role permissions in settings.php, granting both a field
    // permission and an unrelated one.
    $this->writeSettings([
      'config' => [
        "user.role.$rid" => [
          'permissions' => [
            9998 => (object) [
              'value' => 'access content overview',
              'required' => TRUE,
            ],
            9999 => (object) [
              'value' => 'view body',
              'required' => TRUE,
            ],
          ],
        ],
      ],
    ]);

    // The grid shows the stored permissions, not the overridden ones.
    $this->drupalGet($path);
    $assert->checkboxChecked("permissions[create body][$rid]");
    $assert->checkboxNotChecked("permissions[view body][$rid]");

    $this->submitForm([
      "permissions[edit body][$rid]" => TRUE,
    ], 'Save settings');

    $permissions = $this->container->get('config.storage')->read("user.role.$rid")['permissions'];
    $this->assertContains('create body', $permissions);
    $this->assertContains('edit body', $permissions);
    $this->assertNotContains('view body', $permissions);
    $this->assertNotContains('access content overview', $permissions);
  }

}
