<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types = 1);

namespace SprykerEcoTest\Zed\Vertex\Business;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\StoreTransfer;
use Generated\Shared\Transfer\VertexAuthResponseTransfer;
use Generated\Shared\Transfer\VertexCalculationRequestTransfer;
use Generated\Shared\Transfer\VertexConfigTransfer;
use Generated\Shared\Transfer\VertexSuppliesTransfer;
use SprykerEco\Client\Vertex\Api\V2\Builder\VertexSuppliesApiRequestBuilder;
use SprykerEco\Client\Vertex\VertexClient;
use SprykerEco\Client\Vertex\VertexFactory;
use SprykerEco\Zed\Vertex\Communication\Plugin\Quote\CalculableObjectCustomerWithVertexCodeExpanderPlugin;
use SprykerEco\Zed\Vertex\Communication\Plugin\Quote\CalculableObjectExpensesWithVertexCodeExpanderPlugin;
use SprykerEco\Zed\Vertex\Communication\Plugin\Quote\CalculableObjectItemWithVertexSpecificFieldsExpanderPlugin;
use SprykerEco\Zed\Vertex\VertexDependencyProvider;
use SprykerEcoTest\Zed\Vertex\VertexBusinessTester;

/**
 * Auto-generated group annotations
 *
 * @group SprykerEcoTest
 * @group Zed
 * @group Vertex
 * @group Business
 * @group Facade
 * @group VertexFacadeCalculationTaxMetadataTest
 * Add your own group annotations below this line
 */
class VertexFacadeCalculationTaxMetadataTest extends Unit
{
    protected const string SHIPMENT_EXPENSE_TYPE = 'SHIPMENT_EXPENSE_TYPE';

    protected const string CUSTOMER_REFERENCE = 'test-customer-reference';

    protected VertexBusinessTester $tester;

    protected StoreTransfer $storeTransfer;

    protected ?VertexCalculationRequestTransfer $capturedVertexCalculationRequestTransfer = null;

    public function setUp(): void
    {
        parent::setUp();

        $this->tester->mockVertexConfigResolver();
        $this->storeTransfer = $this->tester->haveStore([StoreTransfer::COUNTRIES => ['US']], false);
        $this->tester->setDependency(VertexDependencyProvider::PLUGINS_CALCULABLE_OBJECT_VERTEX_EXPANDER, [
            new CalculableObjectCustomerWithVertexCodeExpanderPlugin(),
            new CalculableObjectExpensesWithVertexCodeExpanderPlugin(),
            new CalculableObjectItemWithVertexSpecificFieldsExpanderPlugin(),
        ]);
        $this->mockVertexClientCapturingCalculationRequest();
    }

    public function testRecalculateSendsItemTaxMetadataSetByExpanderPluginsToVertex(): void
    {
        // Arrange
        $calculableObjectTransfer = $this->tester->createCalculableObjectTransfer($this->storeTransfer);

        // Act
        $this->tester->getFacade()->recalculate($calculableObjectTransfer);

        // Assert
        $vertexRequestBody = $this->buildVertexRequestBody();

        foreach ($calculableObjectTransfer->getItems() as $itemIndex => $itemTransfer) {
            $itemTaxMetadataTransfer = $itemTransfer->getTaxMetadataOrFail();
            $lineItem = $this->findLineItemById($vertexRequestBody, sprintf('%s_%s', $itemTransfer->getSku(), $itemIndex));

            $this->assertSame(
                $itemTaxMetadataTransfer->getProduct()['productClass'],
                $lineItem['product']['productClass'] ?? null,
                'The product class set by the item expander plugin must reach the Vertex request line item.',
            );
            $this->assertSame(
                $itemTaxMetadataTransfer->getFlexibleFields(),
                $lineItem['flexibleFields'] ?? null,
                'The flexible fields set by the item expander plugin must reach the Vertex request line item.',
            );
        }
    }

    public function testRecalculateSendsShipmentExpenseTaxMetadataSetByExpanderPluginsToVertex(): void
    {
        // Arrange
        $calculableObjectTransfer = $this->tester->createCalculableObjectTransfer($this->storeTransfer);

        // Act
        $this->tester->getFacade()->recalculate($calculableObjectTransfer);

        // Assert
        $vertexRequestBody = $this->buildVertexRequestBody();

        foreach ($calculableObjectTransfer->getExpenses() as $expenseHash => $expenseTransfer) {
            if ($expenseTransfer->getType() !== static::SHIPMENT_EXPENSE_TYPE) {
                continue;
            }

            $lineItem = $this->findLineItemById($vertexRequestBody, (string)$expenseHash);

            $this->assertSame(
                $expenseTransfer->getTaxMetadataOrFail()->getProduct()['productClass'],
                $lineItem['product']['productClass'] ?? null,
                'The product class set by the expense expander plugin must reach the Vertex request shipment line item.',
            );
        }
    }

    public function testRecalculateSendsSaleTaxMetadataSetByExpanderPluginsToVertex(): void
    {
        // Arrange
        $calculableObjectTransfer = $this->tester->createCalculableObjectTransfer($this->storeTransfer);
        $calculableObjectTransfer->getCustomerOrFail()->setCustomerReference(static::CUSTOMER_REFERENCE);

        // Act
        $this->tester->getFacade()->recalculate($calculableObjectTransfer);

        // Assert
        $vertexRequestBody = $this->buildVertexRequestBody();

        $this->assertNotEmpty($calculableObjectTransfer->getTaxMetadataOrFail()->getCustomer()['customerCode']['classCode']);
        $this->assertSame(
            $calculableObjectTransfer->getTaxMetadataOrFail()->getCustomer()['customerCode'],
            $vertexRequestBody['customer']['customerCode'] ?? null,
            'The customer class code set by the customer expander plugin must reach the Vertex request.',
        );
    }

    protected function mockVertexClientCapturingCalculationRequest(): void
    {
        $vertexClientMock = $this->createMock(VertexClient::class);
        $vertexClientMock->method('authenticate')->willReturn(
            (new VertexAuthResponseTransfer())
                ->setAccessToken('test-token')
                ->setExpiresIn(1000),
        );
        $vertexClientMock->method('calculateTax')->willReturnCallback(
            function (VertexCalculationRequestTransfer $vertexCalculationRequestTransfer, VertexConfigTransfer $vertexConfigTransfer) {
                $this->capturedVertexCalculationRequestTransfer = $vertexCalculationRequestTransfer->setVertexConfiguration($vertexConfigTransfer);

                return $this->tester->haveVertexCalculationResponseTransfer(['isSuccessful' => true]);
            },
        );

        $this->tester->setDependency(VertexDependencyProvider::CLIENT_VERTEX, $vertexClientMock);
    }

    /**
     * Runs the captured Zed request through the real client builders, so the assertions see the body that goes over HTTP.
     *
     * @return array<string, mixed>
     */
    protected function buildVertexRequestBody(): array
    {
        $this->assertNotNull($this->capturedVertexCalculationRequestTransfer, 'The Vertex client was expected to be called.');

        $vertexSuppliesTransfer = (new VertexFactory())
            ->createSuppliesQuotationRequestBuilder()
            ->build($this->capturedVertexCalculationRequestTransfer, new VertexSuppliesTransfer());

        return (new VertexSuppliesApiRequestBuilder())->buildVertexSuppliesRequest($vertexSuppliesTransfer);
    }

    /**
     * @param array<string, mixed> $vertexRequestBody
     *
     * @return array<string, mixed>
     */
    protected function findLineItemById(array $vertexRequestBody, string $lineItemId): array
    {
        foreach ($vertexRequestBody['lineItems'] as $lineItem) {
            if ($lineItem['lineItemId'] === $lineItemId) {
                return $lineItem;
            }
        }

        $this->fail(sprintf('Line item "%s" was not found in the Vertex request body.', $lineItemId));
    }
}
