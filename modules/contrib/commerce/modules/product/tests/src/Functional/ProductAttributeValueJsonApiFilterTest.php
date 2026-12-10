<?php

namespace Drupal\Tests\commerce_product\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\Tests\commerce\Functional\CommerceBrowserTestBase;
use Drupal\Tests\commerce_product\Traits\ProductAttributeTestTrait;
use Drupal\commerce_product\Entity\ProductVariationType;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;

/**
 * Tests filtering product attribute values via JSON:API.
 *
 * @group commerce
 */
class ProductAttributeValueJsonApiFilterTest extends CommerceBrowserTestBase {

  use ProductAttributeTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product',
    'jsonapi',
  ];

  /**
   * The color attribute values, keyed by name.
   *
   * @var \Drupal\commerce_product\Entity\ProductAttributeValueInterface[]
   */
  protected $colors;

  /**
   * The products, keyed by color.
   *
   * @var \Drupal\commerce_product\Entity\ProductInterface[]
   */
  protected $products;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->attributeFieldManager = $this->container->get('commerce_product.attribute_field_manager');
    $variation_type = ProductVariationType::load('default');
    $this->colors = $this->createAttributeSet($variation_type, 'color', [
      'black' => 'Black',
      'white' => 'White',
    ]);
    foreach ($this->colors as $key => $color) {
      $variation = $this->createEntity('commerce_product_variation', [
        'type' => 'default',
        'sku' => $this->randomMachineName(),
        'price' => ['number' => '10.00', 'currency_code' => 'USD'],
        'attribute_color' => $color,
      ]);
      $this->products[$key] = $this->createEntity('commerce_product', [
        'type' => 'default',
        'title' => $color->getName() . ' product',
        'stores' => [$this->store],
        'variations' => [$variation],
      ]);
    }

    // Add the JSON:API routes for the new attribute.
    $this->container->get('router.builder')->rebuild();

    $this->drupalLogout();
    $this->grantPermissions(Role::load(RoleInterface::ANONYMOUS_ID), [
      'access content',
      'view commerce_product',
    ]);
  }

  /**
   * Tests filtering attribute values.
   */
  public function testFilterAttributeValues(): void {
    $path = '/jsonapi/commerce_product_attribute_value/color';
    $this->assertEqualsCanonicalizing([
      $this->colors['black']->uuid(),
      $this->colors['white']->uuid(),
    ], $this->getCollectionIds($path, []));
    $this->assertSame([$this->colors['black']->uuid()], $this->getCollectionIds($path, [
      'filter[name]' => 'Black',
    ]));
    $this->assertSame([$this->colors['white']->uuid()], $this->getCollectionIds($path, [
      'filter[id]' => $this->colors['white']->uuid(),
    ]));

    // Without "access content", the filter matches nothing.
    Role::load(RoleInterface::ANONYMOUS_ID)->revokePermission('access content')->save();
    $this->assertSame([], $this->getCollectionIds($path, [
      'filter[name]' => 'Black',
    ]));
  }

  /**
   * Tests filtering products by a variation attribute value.
   */
  public function testFilterProductsByAttributeValue(): void {
    $this->assertSame([$this->products['black']->uuid()], $this->getCollectionIds('/jsonapi/commerce_product/default', [
      'filter[variations.attribute_color.name]' => 'Black',
    ]));
  }

  /**
   * Requests a JSON:API collection and returns the resource IDs.
   *
   * @param string $path
   *   The collection path.
   * @param array $query
   *   The query parameters.
   *
   * @return string[]
   *   The resource IDs.
   */
  protected function getCollectionIds(string $path, array $query): array {
    $body = $this->drupalGet($path, ['query' => $query], ['Accept' => 'application/vnd.api+json']);
    $this->assertSession()->statusCodeEquals(200);
    $document = Json::decode($body);
    return array_column($document['data'], 'id');
  }

}
