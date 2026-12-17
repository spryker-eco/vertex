<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types = 1);

namespace SprykerEco\Client\Vertex\Builder\Supplies\LineItem;

use Generated\Shared\Transfer\VertexItemTransfer;
use Generated\Shared\Transfer\VertexLineItemTransfer;
use Generated\Shared\Transfer\VertexShipmentTransfer;
use SprykerEco\Client\Vertex\Builder\VertexLineItemBuilderInterface;

class VertexLineItemMetadataBuilder implements VertexLineItemBuilderInterface
{
    public function build(VertexItemTransfer|VertexShipmentTransfer $itemTransfer, VertexLineItemTransfer $vertexLineItemTransfer): VertexLineItemTransfer
    {
        $taxMetadata = $this->filterArrayEmptyValues($itemTransfer->getTaxMetadata());

        return $vertexLineItemTransfer->setTaxMetadata($taxMetadata);
    }

    /**
     * @param array<mixed> $metadataArray
     *
     * @return array<mixed>
     */
    protected function filterArrayEmptyValues(array $metadataArray): array
    {
        foreach ($metadataArray as $key => $value) {
            if (!$value) {
                unset($metadataArray[$key]);

                continue;
            }

            if (!is_array($value)) {
                continue;
            }

            $filteredValue = $this->filterArrayEmptyValues($value);

            if (!$filteredValue) {
                unset($metadataArray[$key]);

                continue;
            }

            $metadataArray[$key] = $filteredValue;
        }

        return $metadataArray;
    }
}
