<?php

namespace Drupal\Tests\field_permissions\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that overridden role permissions are not saved by the admin form.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
class CustomAccessConfigOverrideTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'entity_test',
    'field_permissions',
  ];

  /**
   * Tests submitting the admin form with a role permission override.
   */
  public function testOverriddenPermissionsAreNotSaved(): void {
    $this->installEntitySchema('entity_test');
    $field_storage = FieldStorageConfig::create([
      'field_name' => 'test_field',
      'type' => 'text',
      'entity_type' => 'entity_test',
    ]);
    $field_storage->setThirdPartySetting('field_permissions', 'permission_type', 'custom');
    $field_storage->save();
    Role::create(['id' => 'editor', 'label' => 'Editor'])->save();

    $GLOBALS['config']['user.role.editor']['permissions'][] = 'administer users';

    $form = [];
    $form_state = new FormState();
    $form_state->setValues([
      'type' => 'custom',
      'permissions' => ['view test_field' => ['editor' => 1]],
    ]);
    $this->container->get('plugin.field_permissions.types.manager')
      ->createInstance('custom', [], $field_storage)
      ->submitAdminForm($form, $form_state, $this->container->get('entity_type.manager')->getStorage('user_role'));

    $role = $this->container->get('config.storage')->read('user.role.editor');
    $this->assertSame(['view test_field'], $role['permissions']);
  }

}
