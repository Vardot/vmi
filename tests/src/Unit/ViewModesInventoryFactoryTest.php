<?php

declare(strict_types=1);

namespace Drupal\Tests\vmi\Unit;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\vmi\ViewModesInventoryFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which entity types the View Modes Inventory templates are applied to.
 */
#[CoversClass(ViewModesInventoryFactory::class)]
#[Group('vmi')]
class ViewModesInventoryFactoryTest extends UnitTestCase {

  /**
   * The mapping vmi ships for the card view mode.
   */
  protected const CARD_MAPPING = [
    'label' => 'Card',
    'config_template' => '/src/assets/config_templates/CONTENT_TYPE_NAME/core.entity_view_display.node.CONTENT_TYPE_NAME.card.yml',
    'config_name' => 'core.entity_view_display.node.CONTENT_TYPE_NAME.card',
    'canvas_config_template' => '/src/assets/config_templates/CONTENT_TYPE_NAME/canvas.content_template.node.CONTENT_TYPE_NAME.card.yml',
    'canvas_config_name' => 'canvas.content_template.node.CONTENT_TYPE_NAME.card',
  ];

  /**
   * Entity types other than node, with one of their bundles.
   *
   * @return array<string, array{string, string}>
   *   The entity type and bundle.
   */
  public static function nonNodeBundles(): array {
    return [
      'taxonomy term' => ['taxonomy_term', 'tags'],
      'media' => ['media', 'image'],
      'block content' => ['block_content', 'basic'],
      'user' => ['user', 'user'],
    ];
  }

  /**
   * Tests that a bundle of another entity type gets no node config.
   */
  #[DataProvider('nonNodeBundles')]
  public function testNonNodeBundleGetsNoConfig(string $entity_type, string $bundle): void {
    $config_factory = $this->createMock(ConfigFactoryInterface::class);
    $config_factory->expects($this->never())->method('get');
    $config_factory->expects($this->never())->method('getEditable');
    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->expects($this->never())->method('getModule');

    $factory = new ViewModesInventoryFactory(
      $config_factory,
      $this->createMock(TranslationInterface::class),
      $module_handler
    );
    $factory->mapViewModeWithLayout('card', $entity_type, $bundle, self::CARD_MAPPING);
  }

  /**
   * Tests that a node bundle still goes on to import the templates.
   */
  public function testNodeBundleImportsTheTemplates(): void {
    $theme = $this->createMock(ImmutableConfig::class);
    $theme->method('get')->with('default')->willReturn('olivero');
    $config_factory = $this->createMock(ConfigFactoryInterface::class);
    $config_factory->expects($this->once())
      ->method('get')
      ->with('system.theme')
      ->willReturn($theme);
    // Reading the module path is the first step of importing a template; stop
    // there, since the template files are not available to a unit test.
    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->expects($this->once())
      ->method('getModule')
      ->with('vmi')
      ->willThrowException(new \LogicException('Template import started.'));

    $factory = new ViewModesInventoryFactory(
      $config_factory,
      $this->createMock(TranslationInterface::class),
      $module_handler
    );

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Template import started.');
    $factory->mapViewModeWithLayout('card', 'node', 'article', self::CARD_MAPPING);
  }

}
