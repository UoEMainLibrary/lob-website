<?php

declare(strict_types=1);

namespace Drupal\Tests\field_permissions\Kernel;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\Entity\BaseFieldOverride;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that base fields pass through the field access hooks untouched.
 *
 * Field permissions only manage configurable fields. A base field such as the
 * taxonomy term description is display-configurable, so it gets past the
 * isDisplayConfigurable() check in field_permissions_entity_field_access(),
 * but its storage is not a FieldStorageConfig and it must be left alone.
 *
 * @group field_permissions
 *
 * @see https://www.drupal.org/project/field_permissions/issues/3373500
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
final class BaseFieldAccessTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'field_permissions',
    'filter',
    'system',
    'taxonomy',
    'text',
    'user',
  ];

  /**
   * A term in the tags vocabulary.
   */
  protected TermInterface $term;

  /**
   * A user without any field permissions.
   */
  protected UserInterface $account;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();

    // A configurable field with custom permissions, as a control: the same
    // account must be denied access to it.
    FieldStorageConfig::create([
      'field_name' => 'field_secret',
      'entity_type' => 'taxonomy_term',
      'type' => 'string',
      'third_party_settings' => [
        'field_permissions' => [
          'permission_type' => FieldPermissionTypeInterface::ACCESS_CUSTOM,
        ],
      ],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_secret',
      'entity_type' => 'taxonomy_term',
      'bundle' => 'tags',
    ])->save();

    $this->term = Term::create([
      'vid' => 'tags',
      'name' => 'Term',
      'description' => 'Description',
      'field_secret' => 'Secret',
    ]);
    $this->term->save();

    // The first user created is uid 1, which bypasses access checks.
    $this->createUser();
    $this->account = $this->createUser();
  }

  /**
   * Tests that a display-configurable base field is not access-controlled.
   */
  public function testBaseFieldIsIgnored(): void {
    $items = $this->term->get('description');
    $field_definition = $items->getFieldDefinition();
    $this->assertInstanceOf(BaseFieldDefinition::class, $field_definition);
    $this->assertTrue($field_definition->isDisplayConfigurable('view'));
    $this->assertTrue($field_definition->isDisplayConfigurable('form'));

    foreach (['view', 'edit'] as $operation) {
      $result = field_permissions_entity_field_access($operation, $field_definition, $this->account, $items);
      $this->assertTrue($result->isNeutral(), "The $operation result for a base field is neutral.");
      $this->assertTrue($items->access($operation, $this->account), "The base field is accessible for $operation.");
    }

    $result = field_permissions_jsonapi_entity_field_filter_access($field_definition, $this->account);
    $this->assertTrue($result->isNeutral());

    $this->assertSame(FieldPermissionTypeInterface::ACCESS_PUBLIC, $this->container->get('field_permissions.permissions_service')->fieldGetPermissionType($field_definition->getFieldStorageDefinition()));

    // The configurable field is still access-controlled for the same account.
    $secret = $this->term->get('field_secret');
    $result = field_permissions_entity_field_access('view', $secret->getFieldDefinition(), $this->account, $secret);
    $this->assertTrue($result->isForbidden());
    $this->assertFalse($secret->access('view', $this->account));
  }

  /**
   * Tests that a bundle override of a base field is not access-controlled.
   */
  public function testBaseFieldOverrideIsIgnored(): void {
    $base_field = $this->term->getFieldDefinition('description');
    BaseFieldOverride::createFromBaseFieldDefinition($base_field, 'tags')
      ->setLabel('Overridden description')
      ->save();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();

    $term = Term::load($this->term->id());
    $items = $term->get('description');
    $field_definition = $items->getFieldDefinition();
    $this->assertInstanceOf(BaseFieldOverride::class, $field_definition);
    $this->assertInstanceOf(BaseFieldDefinition::class, $field_definition->getFieldStorageDefinition());

    foreach (['view', 'edit'] as $operation) {
      $result = field_permissions_entity_field_access($operation, $field_definition, $this->account, $items);
      $this->assertTrue($result->isNeutral(), "The $operation result for a base field override is neutral.");
      $this->assertTrue($items->access($operation, $this->account), "The base field override is accessible for $operation.");
    }

    $result = field_permissions_jsonapi_entity_field_filter_access($field_definition, $this->account);
    $this->assertTrue($result->isNeutral());
  }

}
