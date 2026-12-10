<?php

declare(strict_types=1);

namespace Tests\Feature\PaymentGateway;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/**
 * Sandbox stand-ins for MoMo and ZaloPay. No test ever reaches a real provider: every HTTP call is
 * faked and every callback is signed here with the same published formulas the gateways verify.
 */
trait PaymentGatewayFakes
{
    protected function configureMomo(): void
    {
        config()->set('services.momo.partner_code', 'MOMOTEST');
        config()->set('services.momo.access_key', 'test-access-key');
        config()->set('services.momo.secret_key', 'test-secret-key');
        config()->set('services.momo.endpoint', 'https://momo.test');
        config()->set('services.momo.request_type', 'captureWallet');
    }

    protected function configureZaloPay(): void
    {
        config()->set('services.zalopay.app_id', '2553');
        config()->set('services.zalopay.key1', 'test-key-one');
        config()->set('services.zalopay.key2', 'test-key-two');
        config()->set('services.zalopay.endpoint', 'https://zalopay.test');
    }

    /**
     * Http::fake() keeps the first matching stub, so a test that changes the provider's answer
     * starts again from a fresh factory.
     *
     * @param  array<string, mixed>  $stubs
     */
    protected function refakeHttp(array $stubs): void
    {
        Http::swap(new Factory);
        Http::fake($stubs);
    }

    protected function fakeMomoCreate(): void
    {
        Http::fake(['momo.test/v2/gateway/api/create' => Http::response([
            'resultCode' => 0, 'message' => 'Successful.', 'payUrl' => 'https://momo.test/pay/abc',
        ])]);
    }

    protected function fakeZaloPayCreate(): void
    {
        Http::fake(['zalopay.test/v2/create' => Http::response([
            'return_code' => 1, 'return_message' => 'Giao dịch thành công', 'order_url' => 'https://zalopay.test/pay/abc',
        ])]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function momoIpn(string $merchantRef, int $amount, int $resultCode = 0, array $overrides = [], ?string $secret = null): array
    {
        $payload = array_merge([
            'partnerCode' => 'MOMOTEST',
            'orderId' => $merchantRef,
            'requestId' => $merchantRef,
            'amount' => $amount,
            'orderInfo' => 'Thanh toan don hang',
            'orderType' => 'momo_wallet',
            'transId' => 4088878653,
            'resultCode' => $resultCode,
            'message' => $resultCode === 0 ? 'Successful.' : 'Failed.',
            'payType' => 'qr',
            'responseTime' => 1700000000000,
            'extraData' => '',
        ], $overrides);

        $raw = 'accessKey=test-access-key&amount='.$payload['amount'].'&extraData='.$payload['extraData']
            .'&message='.$payload['message'].'&orderId='.$payload['orderId'].'&orderInfo='.$payload['orderInfo']
            .'&orderType='.$payload['orderType'].'&partnerCode='.$payload['partnerCode'].'&payType='.$payload['payType']
            .'&requestId='.$payload['requestId'].'&responseTime='.$payload['responseTime']
            .'&resultCode='.$payload['resultCode'].'&transId='.$payload['transId'];
        $payload['signature'] = hash_hmac('sha256', $raw, $secret ?? 'test-secret-key');

        return $payload;
    }

    /** @return array{data: string, mac: string} */
    protected function zaloPayCallback(string $appTransId, int $amount, ?string $key2 = null): array
    {
        $data = json_encode([
            'app_id' => 2553, 'app_trans_id' => $appTransId, 'app_time' => 1700000000000,
            'app_user' => 'user', 'amount' => $amount, 'embed_data' => '{}', 'item' => '[]',
            'zp_trans_id' => 231117000000001, 'server_time' => 1700000001000, 'channel' => 38,
        ]) ?: '';

        return ['data' => $data, 'mac' => hash_hmac('sha256', $data, $key2 ?? 'test-key-two')];
    }
}
