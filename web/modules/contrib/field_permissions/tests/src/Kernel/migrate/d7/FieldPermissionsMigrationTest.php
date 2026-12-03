<?php

namespace Drupal\Tests\field_permissions\Kernel\migrate\d7;

use Drupal\field\Entity\FieldStorageConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Drupal 7 field permission settings migration.
 *
 * @group field_permissions
 * @group migrate_drupal_7
 */
#[Group('field_permissions')]
#[Group('migrate_drupal_7')]
#[RunTestsInSeparateProcesses]
class FieldPermissionsMigrationTest extends FieldPermissionsMigrateDrupal7TestBase {

  /**
   * Tests field_permissions migration.
   */
  public function testFieldPermissionsMigration() {
    $this->executeMigrations(['d7_field']);
    $storage_after_permission_set = FieldStorageConfig::loadByName('node', 'body');
    $this->assertSame([
      'field_permissions' => [
        'permission_type' => 'custom',
      ],
    ], $storage_after_permission_set->get('third_party_settings'));
    // When field_permissions is not set.
    $storage_after_permission_not_set = FieldStorageConfig::loadByName('node', 'body1');
    $this->assertSame([
      'field_permissions' => [
        'permission_type' => 'public',
      ],
    ], $storage_after_permission_not_set->get('third_party_settings'));
  }

}
