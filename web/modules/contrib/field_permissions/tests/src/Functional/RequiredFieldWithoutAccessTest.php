<?php

declare(strict_types=1);

namespace Drupal\Tests\field_permissions\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests required fields the user has no permission to edit.
 *
 * @group field_permissions
 */
#[Group('field_permissions')]
#[RunTestsInSeparateProcesses]
final class RequiredFieldWithoutAccessTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'datetime_range',
    'field_permissions',
    'file',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article']);

    $fields = [
      'field_logo' => ['file', 'file_generic'],
      'field_period' => ['daterange', 'daterange_default'],
    ];
    $form_display = \Drupal::service('entity_display.repository')->getFormDisplay('node', 'article');
    foreach ($fields as $field_name => [$type, $widget]) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'node',
        'type' => $type,
        'third_party_settings' => [
          'field_permissions' => [
            'permission_type' => FieldPermissionTypeInterface::ACCESS_CUSTOM,
          ],
        ],
      ])->save();
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'node',
        'bundle' => 'article',
        'label' => $field_name,
        'required' => TRUE,
      ])->save();
      $form_display->setComponent($field_name, ['type' => $widget]);
    }
    $form_display->save();
  }

  /**
   * Tests that hidden required fields do not block the form submission.
   */
  public function testHiddenRequiredFields(): void {
    // A user who may not create either field never sees the widgets, and must
    // still be able to save the node.
    $this->drupalLogin($this->drupalCreateUser(['create article content']));
    $this->drupalGet('node/add/article');
    $this->assertSession()->fieldNotExists('files[field_logo_0]');
    $this->assertSession()->fieldNotExists('field_period[0][value][date]');
    $this->submitForm(['title[0][value]' => 'Hidden fields'], 'Save');
    $this->assertSession()->pageTextNotContains('field is required');
    $this->assertSession()->pageTextNotContains('date is required');
    $this->assertSession()->pageTextContains('article Hidden fields has been created.');

    // A user who may create both fields still has them enforced as required.
    $this->drupalLogin($this->drupalCreateUser([
      'create article content',
      'create field_logo',
      'create field_period',
    ]));
    $this->drupalGet('node/add/article');
    $this->assertSession()->fieldExists('files[field_logo_0]');
    $this->assertSession()->fieldExists('field_period[0][value][date]');
    $this->submitForm(['title[0][value]' => 'Visible fields'], 'Save');
    $this->assertSession()->pageTextContains('field_logo field is required.');
    $this->assertSession()->pageTextContains('date is required.');
    $this->assertSession()->pageTextNotContains('article Visible fields has been created.');
  }

}
