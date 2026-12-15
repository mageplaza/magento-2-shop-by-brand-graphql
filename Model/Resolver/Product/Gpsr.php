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

namespace Mageplaza\ShopbybrandGraphQl\Model\Resolver\Product;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\Resolver\BatchRequestItemInterface;
use Magento\Framework\GraphQl\Query\Resolver\BatchResolverInterface;
use Magento\Framework\GraphQl\Query\Resolver\BatchResponse;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\GraphQlCache\Model\CacheableQuery;
use Mageplaza\Shopbybrand\Helper\Data;
use Mageplaza\Shopbybrand\Model\Brand;
use Mageplaza\Shopbybrand\Model\Gpsr\Resolver;

/**
 * Class Gpsr
 * @package Mageplaza\ShopbybrandGraphQl\Model\Resolver\Product
 */
class Gpsr implements BatchResolverInterface
{
    /**
     * @var Data
     */
    protected $helperData;

    /**
     * @var Resolver
     */
    protected $gpsrResolver;

    /**
     * @var CacheableQuery
     */
    protected $cacheableQuery;

    /**
     * Gpsr constructor.
     *
     * @param Data $helperData
     * @param Resolver $gpsrResolver
     * @param CacheableQuery $cacheableQuery
     */
    public function __construct(
        Data $helperData,
        Resolver $gpsrResolver,
        CacheableQuery $cacheableQuery
    ) {
        $this->helperData     = $helperData;
        $this->gpsrResolver   = $gpsrResolver;
        $this->cacheableQuery = $cacheableQuery;
    }

    /**
     * @param ContextInterface $context
     * @param Field $field
     * @param array $requests
     *
     * @return BatchResponse
     */
    public function resolve(ContextInterface $context, Field $field, array $requests): BatchResponse
    {
        $response = new BatchResponse();
        if (!$this->helperData->isEnabled()) {
            foreach ($requests as $request) {
                $response->addResponse($request, null);
            }

            return $response;
        }

        $keys = [];
        foreach ($requests as $request) {
            $keys[] = $this->getKey($request);
        }
        $storeId  = (int) $context->getExtensionAttributes()->getStore()->getId();
        $resolved = $this->load(array_values(array_unique(array_filter($keys))), $storeId);
        foreach ($requests as $index => $request) {
            $data = $resolved[$keys[$index]] ?? null;
            $response->addResponse($request, $data === null ? null : $this->toGraphQl($data));
        }

        return $response;
    }

    /**
     * @param BatchRequestItemInterface $request
     *
     * @return int
     */
    protected function getKey(BatchRequestItemInterface $request)
    {
        $value = $request->getValue();

        return isset($value['model']) ? (int) $value['model']->getId() : 0;
    }

    /**
     * @param array $keys
     * @param int $storeId
     *
     * @return array
     */
    protected function load(array $keys, $storeId)
    {
        $resolved = $this->gpsrResolver->resolveByProductIds($keys, $storeId);
        $tags     = [];
        foreach ($resolved as $data) {
            if (!empty($data['option_id'])) {
                $tags[] = Brand::CACHE_TAG . '_o' . $data['option_id'];
            }
        }
        if ($tags) {
            $this->cacheableQuery->addCacheTags(array_values(array_unique($tags)));
        }

        return $resolved;
    }

    /**
     * @param array $data
     *
     * @return array|null
     */
    protected function toGraphQl(array $data)
    {
        $fields = $data['fields'];
        $groups = [];
        foreach (Resolver::GROUPS as $group => $keys) {
            $party = [];
            foreach (['name', 'address', 'email', 'url'] as $i => $suffix) {
                $party[$suffix] = $fields[$keys[$i]] ?? null;
            }
            $groups[$group] = array_filter($party, static function ($item) {
                return $item !== null && $item !== '';
            }) ? $party : null;
        }
        if (!$data['outside_eu']) {
            $groups['eu_rp'] = null;
        }
        if (!$data['has_brand'] || (!$groups['manufacturer'] && !$groups['eu_rp'])) {
            return null;
        }

        return [
            'manufacturer'            => $groups['manufacturer'],
            'eu_responsible_person'   => $groups['eu_rp'],
            'manufacturer_outside_eu' => (bool) $data['outside_eu']
        ];
    }
}
