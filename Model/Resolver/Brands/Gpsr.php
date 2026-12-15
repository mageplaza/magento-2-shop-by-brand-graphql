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

namespace Mageplaza\ShopbybrandGraphQl\Model\Resolver\Brands;

use Magento\Framework\GraphQl\Query\Resolver\BatchRequestItemInterface;
use Mageplaza\ShopbybrandGraphQl\Model\Resolver\Product\Gpsr as ProductGpsr;

/**
 * Class Gpsr
 * @package Mageplaza\ShopbybrandGraphQl\Model\Resolver\Brands
 */
class Gpsr extends ProductGpsr
{
    /**
     * @param BatchRequestItemInterface $request
     *
     * @return int
     */
    protected function getKey(BatchRequestItemInterface $request)
    {
        $value = $request->getValue();

        return (int) ($value['option_id'] ?? 0);
    }

    /**
     * @param array $keys
     * @param int $storeId
     *
     * @return array
     */
    protected function load(array $keys, $storeId)
    {
        return $keys ? $this->gpsrResolver->resolveBrands($keys, $storeId) : [];
    }
}
