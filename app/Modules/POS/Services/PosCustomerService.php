<?php

declare(strict_types=1);

namespace App\Modules\POS\Services;

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\DTOs\CustomerData;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\POS\DTOs\PosCustomerItemData;
use App\Modules\Pricing\Contracts\PriceListDirectory;

final class PosCustomerService
{
    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly PriceListDirectory $priceLists,
        private readonly CreditLedger $credit,
    ) {}

    /**
     * @return list<PosCustomerItemData>
     */
    public function search(?string $q = null, int $limit = 20): array
    {
        $walkIn = $this->customers->walkIn();
        $found = $this->customers->listAll($q, $limit * 2);

        $results = [$this->toItem($walkIn)];
        foreach ($found as $customer) {
            if ($customer->isWalkIn || $customer->status !== CustomerStatus::ACTIVE) {
                continue;
            }
            $results[] = $this->toItem($customer);
            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    public function get(int $customerId): PosCustomerItemData
    {
        $customer = $this->customers->find($customerId) ?? $this->customers->walkIn();

        return $this->toItem($customer);
    }

    private function toItem(CustomerData $customer): PosCustomerItemData
    {
        $effectiveListId = $customer->priceListId ?? $customer->defaultPriceListId;
        $priceList = $this->priceLists->find($effectiveListId);
        $account = $customer->isWalkIn ? null : $this->credit->findAccountByCustomer($customer->id);

        return new PosCustomerItemData(
            id: $customer->id,
            code: $customer->code,
            name: $customer->name,
            phone: $customer->phone,
            customerGroupId: $customer->customerGroupId,
            customerGroupCode: $customer->customerGroupCode,
            customerGroupName: $customer->customerGroupName,
            effectivePriceListId: $effectiveListId,
            effectivePriceListName: $priceList !== null ? $priceList->name : 'Mặc định',
            isWalkIn: $customer->isWalkIn,
            creditEnabled: $customer->creditEnabled,
            outstandingDebt: $account !== null ? $account->balance : '0.00',
        );
    }
}
