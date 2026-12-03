<?php

namespace Drupal\Tests\field_permissions\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;

/**
 * Tests private fields on entity types without an owner.
 *
 * Taxonomy terms implement neither UserInterface nor EntityOwnerInterface, so
 * nobody can be the "author" of the entity. A private field on such an entity
 * must only be accessible to users with the 'access private fields'
 * permission, never to everybody.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
class PrivateAccessOwnerlessEntityTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'taxonomy',
    'field_permissions',
  ];

  /**
   * A term with a value in the private field.
   *
   * @var \Drupal\taxonomy\TermInterface
   */
  protected $term;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['filter', 'user']);
    // Burn uid 1 so test subjects are never the super user.
    User::create(['name' => 'uid1'])->save();

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    $storage = FieldStorageConfig::create([
      'field_name' => 'field_private',
      'type' => 'string',
      'entity_type' => 'taxonomy_term',
    ]);
    $storage->setThirdPartySetting('field_permissions', 'permission_type', 'private');
    $storage->save();
    FieldConfig::create([
      'field_name' => 'field_private',
      'entity_type' => 'taxonomy_term',
      'bundle' => 'tags',
    ])->save();

    $this->term = Term::create([
      'vid' => 'tags',
      'name' => 'Public term',
      'field_private' => 'secret',
    ]);
    $this->term->save();
  }

  /**
   * Anonymous and authenticated users without the permission are denied.
   */
  public function testUsersWithoutPermissionAreDenied(): void {
    $anonymous = new AnonymousUserSession();
    Role::create(['id' => 'viewer', 'label' => 'Viewer', 'permissions' => ['access content']])->save();
    $authenticated = User::create(['name' => 'viewer', 'roles' => ['viewer']]);
    $authenticated->save();

    $service = $this->container->get('field_permissions.permissions_service');
    $items = $this->term->get('field_private');
    $definition = $this->term->getFieldDefinition('field_private');

    foreach ([$anonymous, $authenticated] as $account) {
      $this->assertFalse($service->getFieldAccess('view', $items, $account, $definition));
      $this->assertFalse($service->getFieldAccess('edit', $items, $account, $definition));
      $this->assertFalse($service->hasFieldViewAccessForEveryEntity($account, $definition));
      $this->assertFalse($items->access('view', $account));
      $this->assertFalse($items->access('edit', $account));
    }
  }

  /**
   * Users with 'access private fields' retain access.
   */
  public function testUsersWithPermissionAreGranted(): void {
    Role::create(['id' => 'privileged', 'label' => 'Privileged', 'permissions' => ['access private fields']])->save();
    $user = User::create(['name' => 'privileged', 'roles' => ['privileged']]);
    $user->save();
    $this->assertSame('2', $user->id(), 'Not uid 1.');

    $service = $this->container->get('field_permissions.permissions_service');
    $items = $this->term->get('field_private');
    $definition = $this->term->getFieldDefinition('field_private');

    $this->assertTrue($service->getFieldAccess('view', $items, $user, $definition));
    $this->assertTrue($service->getFieldAccess('edit', $items, $user, $definition));
    $this->assertTrue($service->hasFieldViewAccessForEveryEntity($user, $definition));
    $this->assertTrue($items->access('view', $user));
    $this->assertTrue($items->access('edit', $user));
  }

  /**
   * The field remains editable while the entity is being created.
   */
  public function testNewEntityIsEditable(): void {
    Role::create(['id' => 'creator', 'label' => 'Creator', 'permissions' => ['access content']])->save();
    $user = User::create(['name' => 'creator', 'roles' => ['creator']]);
    $user->save();

    $new_term = Term::create(['vid' => 'tags', 'name' => 'New term']);
    $this->assertTrue($new_term->get('field_private')->access('edit', $user));
  }

}
