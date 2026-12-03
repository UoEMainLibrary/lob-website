<?php

declare(strict_types=1);

namespace Drupal\Tests\field_permissions\Kernel\migrate\d7;

use Drupal\Core\Database\Database;
use Drupal\Tests\migrate\Kernel\MigrateTestBase;

/**
 * Base class for the Drupal 7 migration tests of field_permissions.
 *
 * Drupal 12 removed the Drupal 7 migrations and their test base classes from
 * core. This class therefore extends the generic migrate test base class,
 * which exists on every supported core version, and skips its tests where the
 * Drupal 7 field migration is not available.
 *
 * Every test of the Drupal 7 migration support lives in this directory,
 * extends this class and is in the migrate_drupal_7 group, so that the tests
 * can be removed together once the module stops supporting those migrations.
 */
abstract class FieldPermissionsMigrateDrupal7TestBase extends MigrateTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'field_permissions',
    'file',
    'migrate_drupal',
    'node',
    'options',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!class_exists('Drupal\field\Plugin\migrate\source\d7\Field')) {
      $this->markTestSkipped('Core no longer provides the Drupal 7 migrations.');
    }
    parent::setUp();
    $this->installEntitySchema('node');

    // Load the Drupal 7 fixture into the source database.
    $default_connection = Database::getConnection()->getKey();
    Database::setActiveConnection($this->sourceDatabase->getKey());
    require __DIR__ . '/../../../../fixtures/drupal7.php';
    Database::setActiveConnection($default_connection);
  }

}
