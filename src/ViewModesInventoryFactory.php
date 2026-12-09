<?php

namespace Drupal\vmi;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * View Modes Inventory Factory.
 */
class ViewModesInventoryFactory implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * The config factory service.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The module handler service.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * Constructs the View Modes Inventory Factory object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The translation service. for form alters.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler service.
   */
  public function __construct(ConfigFactoryInterface $config_factory, TranslationInterface $translation, ModuleHandlerInterface $module_handler) {
    $this->configFactory = $config_factory;
    $this->stringTranslation = $translation;
    $this->moduleHandler = $module_handler;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('string_translation'),
      $container->get('module_handler'),
    );
  }

  /**
   * Get data from view_modes.list.yml file.
   *
   * @return array
   *   Data array for the list of default view modes.
   *
   * @throws Exception
   */
  public function getViewModesList() {
    $module_path = $this->moduleHandler->getModule('vmi')->getPath();
    $vmi_filename = DRUPAL_ROOT . '/' . $module_path . '/src/assets/view_modes.list.vmi.yml';

    if (is_file($vmi_filename)) {
      $vmi_list = (array) Yaml::decode(file_get_contents($vmi_filename));
      return $vmi_list;
    }
    else {
      $lookup_message = $this->t('View modes inventory layouts list file does not exist!');
      throw new \Exception($lookup_message);
    }
  }

  /**
   * Get get data from layouts.mapping.yml file.
   *
   * @return array
   *   Data array for the default mapping layouts with view modes.
   *
   * @throws Exception
   */
  public function getLayoutsMapping() {
    $module_path = $this->moduleHandler->getModule('vmi')->getPath();
    $vmi_layout_filename = DRUPAL_ROOT . '/' . $module_path . '/src/assets/layouts.mapping.vmi.yml';

    if (is_file($vmi_layout_filename)) {
      $vmi_layout_list = (array) Yaml::decode(file_get_contents($vmi_layout_filename));
      return $vmi_layout_list;
    }
    else {
      $lookup_message = $this->t('View modes inventory layouts list file does not exist!');
      throw new \Exception($lookup_message);
    }
  }

  /**
   * Map a view mode with default configuration templates.
   *
   * Imports both the core.entity_view_display and canvas.content_template
   * config templates for the selected view mode.
   *
   * @param string $selected_view_mode
   *   Selected view mode in the custom display settings form.
   * @param string $entity_type
   *   Entity type like node, block, user.
   * @param string $bundle_name
   *   Bundle name.
   * @param array $view_mode_mapping
   *   The mapping data for the selected view mode.
   */
  public function mapViewModeWithLayout($selected_view_mode, $entity_type, $bundle_name, array $view_mode_mapping) {
    // Every config template is a node view display or a node content template,
    // so only a node bundle can use them. A bundle of another entity type would
    // get node config for a content type that does not exist.
    if ($entity_type !== 'node') {
      return;
    }

    // Get the default active theme.
    $defaultActiveTheme = $this->configFactory->get('system.theme')->get('default');

    // Import core.entity_view_display config template.
    if (isset($view_mode_mapping['config_template'])
      && isset($view_mode_mapping['config_name'])) {
      $this->importConfigTemplate(
        $bundle_name,
        $defaultActiveTheme,
        $view_mode_mapping['config_template'],
        $view_mode_mapping['config_name']
      );
    }

    // Import canvas.content_template config template from the mapping.
    if (isset($view_mode_mapping['canvas_config_template'])
      && isset($view_mode_mapping['canvas_config_name'])) {
      $this->importConfigTemplate(
        $bundle_name,
        $defaultActiveTheme,
        $view_mode_mapping['canvas_config_template'],
        $view_mode_mapping['canvas_config_name']
      );
    }
    else {
      // Auto-derive canvas config template path from view mode name.
      $canvas_config_template_file = '/src/assets/config_templates/CONTENT_TYPE_NAME/canvas.content_template.node.CONTENT_TYPE_NAME.' . $selected_view_mode . '.yml';
      $canvas_config_name = 'canvas.content_template.node.CONTENT_TYPE_NAME.' . $selected_view_mode;
      $this->importConfigTemplate(
        $bundle_name,
        $defaultActiveTheme,
        $canvas_config_template_file,
        $canvas_config_name
      );
    }
  }

  /**
   * Import a config template file.
   *
   * @param string $bundle_name
   *   Bundle name.
   * @param string $defaultActiveTheme
   *   The default active theme name.
   * @param string $config_template_file
   *   Config template file path relative to the module.
   * @param string $config_name
   *   Config name to map to.
   */
  protected function importConfigTemplate($bundle_name, $defaultActiveTheme, $config_template_file, $config_name) {
    $module_path = $this->moduleHandler->getModule('vmi')->getPath();
    $full_config_template_file = DRUPAL_ROOT . '/' . $module_path . $config_template_file;

    // Skip if the config template file does not exist.
    if (!is_file($full_config_template_file)) {
      return;
    }

    // Resolve the media field name for this bundle.
    $media_field_name = $this->getMediaFieldName($bundle_name);

    // Resolve the description field name for this bundle.
    $description_field_name = $this->getDescriptionFieldName($bundle_name);

    // Replace CONTENT_TYPE_NAME, DEFAULT_ACTIVE_THEME, MEDIA_FIELD_NAME, and
    // DESCRIPTION_FIELD_NAME with resolved values for the config name.
    $real_config_name = str_replace(
      ['CONTENT_TYPE_NAME', 'DEFAULT_ACTIVE_THEME', 'MEDIA_FIELD_NAME', 'DESCRIPTION_FIELD_NAME'],
      [$bundle_name, $defaultActiveTheme, $media_field_name, $description_field_name],
      $config_name
    );

    // Load the config template.
    $config_template_content = file_get_contents($full_config_template_file);

    // Replace CONTENT_TYPE_NAME, DEFAULT_ACTIVE_THEME, MEDIA_FIELD_NAME, and
    // DESCRIPTION_FIELD_NAME with resolved values in the config template.
    $real_config_template_content = str_replace(
      ['CONTENT_TYPE_NAME', 'DEFAULT_ACTIVE_THEME', 'MEDIA_FIELD_NAME', 'DESCRIPTION_FIELD_NAME'],
      [$bundle_name, $defaultActiveTheme, $media_field_name, $description_field_name],
      $config_template_content
    );

    // Parse real config template content to data.
    $real_config_template_content_data = (array) Yaml::decode($real_config_template_content);

    // Filter configs for existing fields with the default supported fields.
    $final_config = $this->filterConfigsForExistingFields($bundle_name, $real_config_template_content_data);

    // Set and save new config value.
    $view_mode_config = $this->configFactory->getEditable($real_config_name);
    $view_mode_config->setData($final_config)->save();
  }

  /**
   * Resolve the media field name for a given bundle.
   *
   * Checks common Drupal CMS and Varbase media field names in priority order:
   * field_featured_image, field_main_image, field_image, field_media,
   * field_video, field_hero_image, field_banner_image, field_thumbnail,
   * field_cover_image, field_photo, field_media_image.
   *
   * @param string $bundle_name
   *   The bundle (content type) machine name.
   *
   * @return string
   *   The resolved media field name.
   */
  public function getMediaFieldName(string $bundle_name): string {
    $candidates = [
      'field_featured_image',
      'field_main_image',
      'field_image',
      'field_media',
      'field_video',
      'field_hero_image',
      'field_banner_image',
      'field_thumbnail',
      'field_cover_image',
      'field_photo',
      'field_media_image',
    ];
    foreach ($candidates as $field_name) {
      $field_config_name = 'field.field.node.' . $bundle_name . '.' . $field_name;
      if (!$this->configFactory->get($field_config_name)->isNew()) {
        return $field_name;
      }
    }
    return 'field_featured_image';
  }

  /**
   * Resolve the description field name for a given bundle.
   *
   * Checks for body first, then field_body, then field_content,
   * then field_description.
   *
   * @param string $bundle_name
   *   The bundle (content type) machine name.
   *
   * @return string
   *   The resolved description field name.
   */
  public function getDescriptionFieldName(string $bundle_name): string {
    $candidates = ['body', 'field_body', 'field_content', 'field_description'];
    foreach ($candidates as $field_name) {
      $field_config_name = 'field.field.node.' . $bundle_name . '.' . $field_name;
      if (!$this->configFactory->get($field_config_name)->isNew()) {
        return $field_name;
      }
    }
    return 'field_description';
  }

  /**
   * Filter configs for existing fields with the default supported fields.
   */
  public function filterConfigsForExistingFields(string $bundle_name, array $config_template_data): array {

    $default_supported_fields = [
      // MEDIA_FIELD_NAME candidates (from getMediaFieldName).
      'field_featured_image',
      'field_main_image',
      'field_image',
      'field_media',
      'field_video',
      'field_hero_image',
      'field_banner_image',
      'field_thumbnail',
      'field_cover_image',
      'field_photo',
      'field_media_image',
      // DESCRIPTION_FIELD_NAME candidates (from getDescriptionFieldName).
      'body',
      'field_body',
      'field_content',
      'field_description',
      // Other optional fields.
      'field_tags',
      'field_seo_analysis',
      'field_seo_description',
      'field_seo_image',
      'field_seo_title',
    ];

    foreach ($default_supported_fields as $default_supported_field) {
      // Check if the config for the field exists for the current bundle name.
      $field_config_name = 'field.field.node.' . $bundle_name . '.' . $default_supported_field;
      $not_existed_default_supported_field = $this->configFactory->get($field_config_name)->isNew();

      if ($not_existed_default_supported_field) {
        // Remove the not existed field from config dependencies.
        if (isset($config_template_data['dependencies'])
          && isset($config_template_data['dependencies']['config'])) {
          foreach ($config_template_data['dependencies']['config'] as $dependencies_config_index => $dependencies_config_item) {
            if ($dependencies_config_item == $field_config_name) {
              array_splice($config_template_data['dependencies']['config'], $dependencies_config_index, 1);
            }
          }
        }

        // Remove the not existed field from content list.
        if (isset($config_template_data['content'])
          && isset($config_template_data['content'][$default_supported_field])) {
          unset($config_template_data['content'][$default_supported_field]);
        }

        // Remove the not existed field from hidden list.
        if (isset($config_template_data['hidden'])
          && isset($config_template_data['hidden'][$default_supported_field])) {
          unset($config_template_data['hidden'][$default_supported_field]);
        }
      }
    }

    return $config_template_data;
  }

}
