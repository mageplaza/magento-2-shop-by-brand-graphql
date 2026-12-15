<?php
/**
 * Mageplaza
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Mageplaza.com license that is
 * available through the world-wide-web at this URL:
 * https://www.mageplaza.com/LICENSE.txt
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 * @category    Mageplaza
 * @package     Mageplaza_ShopbybrandGraphQl
 * @copyright   Copyright (c) Mageplaza (https://www.mageplaza.com/)
 * @license     https://www.mageplaza.com/LICENSE.txt
 */
declare(strict_types=1);

namespace Mageplaza\ShopbybrandGraphQl\Test\Api;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\GraphQlAbstract;
use Mageplaza\Shopbybrand\Helper\Data;

/**
 * Class ProductGpsrTest
 * @package Mageplaza\ShopbybrandGraphQl\Test\Api
 */
class ProductGpsrTest extends GraphQlAbstract
{
    private const SKU = 'simple';

    /**
     * @var AdapterInterface
     */
    private $connection;

    /**
     * @var string
     */
    private $table;

    /**
     * @var array
     */
    private $backup = [];

    /**
     * @var int
     */
    private $optionId;

    protected function setUp(): void
    {
        $objectManager    = Bootstrap::getObjectManager();
        $resource         = $objectManager->get(ResourceConnection::class);
        $this->connection = $resource->getConnection();
        $this->table      = $resource->getTableName('mageplaza_brand');
        $this->optionId   = (int) $this->connection->fetchOne(
            $this->connection->select()
                ->from($this->table, 'option_id')
                ->where('store_id = 0')
                ->order('option_id ASC')
                ->limit(1)
        );
        if (!$this->optionId) {
            $this->markTestSkipped('At least one brand option is required.');
        }
        $this->backup = $this->connection->fetchAll(
            $this->connection->select()->from($this->table)->where('option_id = ?', $this->optionId)
        );
    }

    protected function tearDown(): void
    {
        if (!$this->optionId) {
            return;
        }
        $this->connection->delete($this->table, ['option_id = ?' => $this->optionId]);
        foreach ($this->backup as $row) {
            $this->connection->insert($this->table, $row);
        }
    }

    /**
     * @magentoApiDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testProductGpsrWithStoreHeader()
    {
        $this->saveBrand(0, [
            'gpsr_manufacturer_name'       => 'Default Maker',
            'gpsr_manufacturer_email'      => 'maker@example.com',
            'gpsr_manufacturer_outside_eu' => 1,
            'gpsr_eu_rp_name'              => 'EU Rep',
            'gpsr_eu_rp_url'               => 'https://example.com/rep'
        ]);
        $this->saveBrand(1, ['gpsr_manufacturer_name' => 'Store Maker']);

        $gpsr = $this->queryProduct(['Store' => 'default']);

        $this->assertSame('Store Maker', $gpsr['manufacturer']['name']);
        $this->assertSame('maker@example.com', $gpsr['manufacturer']['email']);
        $this->assertNull($gpsr['manufacturer']['address']);
        $this->assertTrue($gpsr['manufacturer_outside_eu']);
        $this->assertSame('EU Rep', $gpsr['eu_responsible_person']['name']);
        $this->assertSame('https://example.com/rep', $gpsr['eu_responsible_person']['url']);
    }

    /**
     * @magentoApiDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testEmptyGroupAndInsideEuReturnNull()
    {
        $this->saveBrand(0, [
            'gpsr_manufacturer_outside_eu' => 0,
            'gpsr_eu_rp_name'              => 'Ignored Rep',
            'gpsr_manufacturer_name'       => 'Maker'
        ]);

        $gpsr = $this->queryProduct();

        $this->assertSame('Maker', $gpsr['manufacturer']['name']);
        $this->assertNull($gpsr['eu_responsible_person']);
        $this->assertFalse($gpsr['manufacturer_outside_eu']);
    }

    /**
     * @magentoApiDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testNoValuesReturnsNull()
    {
        $this->saveBrand(0, ['gpsr_manufacturer_outside_eu' => 0]);

        $this->assertNull($this->queryProduct());
    }

    /**
     * @magentoApiDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testBrandListGpsr()
    {
        $this->saveBrand(0, ['gpsr_manufacturer_name' => 'Brand Maker']);

        $response = $this->graphQlQuery(
            '{ mpbrand(filter: {option_id: {eq: "' . $this->optionId . '"}}) {'
            . ' items { option_id mp_gpsr { manufacturer { name } eu_responsible_person { name }'
            . ' manufacturer_outside_eu } } } }'
        );

        $item = $response['mpbrand']['items'][0];
        $this->assertSame('Brand Maker', $item['mp_gpsr']['manufacturer']['name']);
        $this->assertNull($item['mp_gpsr']['eu_responsible_person']);
    }

    /**
     * @magentoApiDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default_store shopbybrand/gpsr/enabled 0
     */
    public function testConfigDisabledStillReturnsData()
    {
        $this->saveBrand(0, ['gpsr_manufacturer_name' => 'Still Returned']);

        $gpsr = $this->queryProduct();

        $this->assertSame('Still Returned', $gpsr['manufacturer']['name']);
    }

    /**
     * @param int $storeId
     * @param array $data
     *
     * @return void
     */
    private function saveBrand($storeId, array $data)
    {
        $base = $this->backup ? reset($this->backup) : [];
        unset($base['brand_id']);
        $gpsr = array_fill_keys(array_filter(array_keys($base), static function ($column) {
            return strpos($column, 'gpsr_') === 0;
        }), null);
        $gpsr['gpsr_manufacturer_outside_eu'] = 0;
        $this->connection->delete($this->table, ['option_id = ?' => $this->optionId, 'store_id = ?' => $storeId]);
        $this->connection->insert($this->table, array_merge($base, $gpsr, [
            'option_id' => $this->optionId,
            'store_id'  => $storeId
        ], $data));
        $this->assignBrandToProduct();
    }

    /**
     * @return void
     */
    private function assignBrandToProduct()
    {
        $objectManager = Bootstrap::getObjectManager();
        $code          = $objectManager->get(Data::class)->getAttributeCode();
        $attributeId   = (int) $objectManager->get(EavConfig::class)->getAttribute('catalog_product', $code)->getId();
        $productId     = (int) $objectManager->get(ProductRepositoryInterface::class)->get(self::SKU)->getId();
        $this->connection->insertOnDuplicate(
            $objectManager->get(ResourceConnection::class)->getTableName('catalog_product_entity_int'),
            [
                'attribute_id' => $attributeId,
                'store_id'     => 0,
                'entity_id'    => $productId,
                'value'        => $this->optionId
            ],
            ['value']
        );
    }

    /**
     * @param array $headers
     *
     * @return array|null
     */
    private function queryProduct(array $headers = [])
    {
        $query = '{ products(filter: {sku: {eq: "' . self::SKU . '"}}) { items { sku mp_gpsr {'
            . ' manufacturer { name address email url }'
            . ' eu_responsible_person { name address email url } manufacturer_outside_eu } } } }';

        $response = $this->graphQlQuery($query, [], '', $headers);

        return $response['products']['items'][0]['mp_gpsr'];
    }
}
