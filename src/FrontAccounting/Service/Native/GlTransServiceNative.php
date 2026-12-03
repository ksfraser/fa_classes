<?php

declare(strict_types=1);

namespace FrontAccounting\Service\Native;

use FrontAccounting\Service\Contracts\GlTransService;
use ksfraser\FrontAccounting\NativeResponder\Native\FaGlTransNative;
use ksfraser\FrontAccounting\NativeResponder\Response\ErrorResult;

/**
 * @since 2026-07-09
 * Native implementation of GlTransService wrapping FA core GL functions
 * through the ksf_FA_NativeResponder wrappers.
 */
class GlTransServiceNative implements GlTransService
{
    /**
     * Wrap CREATE_GL_TRANS → add_gl_trans() via NativeResponder.
     *
     * @return float  The amount posted (for total tracking)
     * @throws \RuntimeException On wrapper error.
     */
    public function addGlTrans(
        int $type,
        int $typeNo,
        string $tranDate,
        string $account,
        float $dimensionId,
        float $dimension2Id,
        string $memo,
        float $amount,
        ?string $personCurrency = null,
        string $personType = '',
        int $personId = 0
    ): float {
        $wrapper = new FaGlTransNative();
        $result = $wrapper->dispatch('CREATE_GL_TRANS', [
            'type' => $type,
            'trans_id' => $typeNo,
            'date_' => $tranDate,
            'account' => $account,
            'dimension' => (int)$dimensionId,
            'dimension2' => (int)$dimension2Id,
            'memo_' => $memo,
            'amount' => $amount,
            'currency' => $personCurrency,
            'person_type_id' => ($personType !== '' ? (int)$personType : null),
            'person_id' => $personId,
            'err_msg' => '',
            'rate' => 0,
        ]);
        if ($result instanceof ErrorResult) {
            throw new \RuntimeException($result->message());
        }
        return $amount;
    }

    /**
     * Wrap add_gl_trans_customer().
     *
     * No NativeResponder wrapper exists for add_gl_trans_customer(); retained
     * as a direct FA core call pending a wrapper.
     *
     * @return float  The amount posted
     */
    public function addGlTransCustomer(
        int $type,
        int $typeNo,
        string $tranDate,
        string $account,
        float $dimensionId,
        float $dimension2Id,
        float $amount,
        int $customerId,
        string $errorMsg = ''
    ): float {
        return \add_gl_trans_customer(
            $type, $typeNo, $tranDate, $account,
            $dimensionId, $dimension2Id, $amount,
            $customerId, $errorMsg
        );
    }
}
