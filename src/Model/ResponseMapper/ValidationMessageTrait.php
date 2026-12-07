<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Model\ResponseMapper;

use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseType\Item;
use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseType\ValidationMessage;

trait ValidationMessageTrait
{
    /**
     * Format the validation messages of a response item, one per line.
     *
     * A message names the property it refers to, if DHL sends one: "Error (details.weight): …" or "Error: …".
     */
    private function formatValidationMessages(Item $item): string
    {
        $itemMessages = array_map(
            fn(ValidationMessage $itemMessage): string => (string) $itemMessage->getProperty() !== ''
                ? sprintf(
                    '%s (%s): %s',
                    $itemMessage->getValidationState(),
                    $itemMessage->getProperty(),
                    $itemMessage->getValidationMessage()
                )
                : sprintf('%s: %s', $itemMessage->getValidationState(), $itemMessage->getValidationMessage()),
            $item->getValidationMessages()
        );

        return implode("\n", $itemMessages);
    }
}
