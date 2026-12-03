<?php

namespace Drupal\Tests\field_permissions\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Drupal\comment\CommentManagerInterface;
use Drupal\Core\DependencyInjection\Container;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\field_permissions\FieldPermissionsService;
use Drupal\field_permissions\Plugin\FieldPermissionType\Manager;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\user\RoleInterface;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Tests the field permissions service.
 *
 * @group field_permissions
 *
 * @coversDefaultClass \Drupal\field_permissions\FieldPermissionsService
 */
#[Group('field_permissions')]
class FieldPermissionsServiceTest extends UnitTestCase {

  use ProphecyTrait;
  /**
   * Mock entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Mock user role storage.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy
   */
  protected $roleStorage;

  /**
   * Mock permission type manager.
   *
   * @var \Drupal\field_permissions\Plugin\FieldPermissionType\Manager
   */
  protected $permissionTypeManager;

  /**
   * The field permissions service.
   *
   * @var \Drupal\field_permissions\FieldPermissionsServiceInterface
   */
  protected $fieldPermissionsService;

  /**
   * {@inheritdoc}
   */
  public function setUp():void {
    parent::setUp();

    $this->roleStorage = $this->prophesize(EntityStorageInterface::class);

    $entity_type_manager = $this->prophesize(EntityTypeManagerInterface::class);
    $entity_type_manager->getStorage('user_role')->willReturn($this->roleStorage->reveal());
    $this->entityTypeManager = $entity_type_manager->reveal();

    $permission_type_manager = $this->prophesize(Manager::class);
    $this->permissionTypeManager = $permission_type_manager->reveal();

    $this->fieldPermissionsService = new FieldPermissionsService($this->entityTypeManager, $this->permissionTypeManager);
  }

  /**
   * Test field access method.
   *
   * @covers ::getFieldAccess
   *
   * @dataProvider providerTestGetFieldAccess
   */
  #[DataProvider('providerTestGetFieldAccess')]
  public function testGetFieldAccess($operation, $roles, $admin_roles, $permission, $expected_access) {
    $field_item_list = $this->prophesize(FieldItemListInterface::class)->reveal();

    // Administrative access is determined by the role's "is admin" flag, not
    // by its machine name.
    $role_entities = [];
    foreach ($roles as $role_id) {
      $role = $this->prophesize(RoleInterface::class);
      $role->isAdmin()->willReturn(in_array($role_id, $admin_roles, TRUE));
      $role_entities[$role_id] = $role->reveal();
    }
    $this->roleStorage->loadMultiple($roles)->willReturn($role_entities);

    $account = $this->prophesize(AccountInterface::class);
    $account->getRoles()->willReturn($roles);
    $field_definition = $this->prophesize(FieldDefinitionInterface::class);
    $storage = $this->prophesize(FieldStorageConfigInterface::class);
    $storage->getThirdPartySetting('field_permissions', 'permission_type', FieldPermissionTypeInterface::ACCESS_PUBLIC)->willReturn($permission);
    $field_definition->getFieldStorageDefinition()->willReturn($storage->reveal());

    $this->assertEquals($expected_access, $this->fieldPermissionsService->getFieldAccess($operation, $field_item_list, $account->reveal(), $field_definition->reveal()));
  }

  /**
   * Data provider for ::testGetFieldAccess.
   */
  public static function providerTestGetFieldAccess(): \Generator {
    yield 'Administrator access' => ['view', ['site_admin'], ['site_admin'], 'foo', TRUE];
    yield 'No Admin roles, public access' => ['view', ['blah'], [], FieldPermissionTypeInterface::ACCESS_PUBLIC, TRUE];
  }

  /**
   * Test the comment field method.
   *
   * @covers ::isCommentField
   */
  public function testIsCommentField() {
    $field_definition = $this->prophesize(FieldDefinitionInterface::class);

    // Comment module not enabled.
    $container = new Container();
    \Drupal::setContainer($container);
    $this->assertFalse($this->fieldPermissionsService->isCommentField($field_definition->reveal()));

    // Comment module enabled, no comment fields.
    $comment_manager = $this->prophesize(CommentManagerInterface::class);
    $comment_manager->getFields(Argument::any())->willReturn([]);
    $container->set('comment.manager', $comment_manager->reveal());
    $this->assertFalse($this->fieldPermissionsService->isCommentField($field_definition->reveal()));

    // Comment module enabled, no matching fields.
    $field_definition->getName()->willReturn('foo_field');
    $field_definition->getTargetEntityTypeId()->willReturn('foo');
    $comment_manager->getFields('foo')->willReturn(['bar_field' => 'bar']);
    $container->set('comment.manager', $comment_manager->reveal());
    $this->assertFalse($this->fieldPermissionsService->isCommentField($field_definition->reveal()));

    // A comment field!
    $comment_manager->getFields('foo')->willReturn(['bar_field' => 'bar', 'foo_field' => 'foo']);
    $container->set('comment.manager', $comment_manager->reveal());
    $this->assertTrue($this->fieldPermissionsService->isCommentField($field_definition->reveal()));
  }

}
