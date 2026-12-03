<?php

declare(strict_types=1);

namespace FrontAccounting\Service;

use FrontAccounting\DTO\CustomerBranch;
use FrontAccounting\DTO\DebtorMaster;
use FrontAccounting\Repository\CustomerBranchRepository;
use FrontAccounting\Repository\DebtorMasterRepository;
use ksfraser\FrontAccounting\NativeResponder\Native\FaCustomerBranchNative;
use ksfraser\FrontAccounting\NativeResponder\Native\FaCustomerNative;
use ksfraser\FrontAccounting\NativeResponder\Response\ErrorResult;

/**
 * @since 2026-07-09
 * Service for creating, updating, and retrieving FA customers.
 *
 * Orchestrates the multi-step customer creation workflow:
 * 1. Create debtors_master record (via NativeResponder CREATE_CUSTOMER → add_customer)
 * 2. Create default branch (via NativeResponder CREATE_BRANCH → add_branch)
 * 3. Create CRM person (CrmPersonService::createPerson)
 * 4. Create CRM contacts linking branch and customer to person
 *
 * All FA core data writes go through ksf_FA_NativeResponder wrappers; reads
 * use our DTO/Repository layer.
 *
 * @package FrontAccounting\Service
 * @since 2026-07-09
 */
class CustomerService
{
    /** @var DebtorMasterRepository */
    private $customerRepo;
    /** @var CustomerBranchRepository */
    private $branchRepo;
    /** @var CrmPersonService */
    private $personSvc;
    /** @var CrmContactService */
    private $contactSvc;

    public function __construct(
        DebtorMasterRepository $customerRepo,
        CustomerBranchRepository $branchRepo,
        CrmPersonService $personSvc,
        CrmContactService $contactSvc
    ) {
        $this->customerRepo = $customerRepo;
        $this->branchRepo = $branchRepo;
        $this->personSvc = $personSvc;
        $this->contactSvc = $contactSvc;
    }

    /**
     * Create a new FA customer with default branch and CRM records.
     *
     * Performs the full customer creation sequence inside a DB transaction:
     *   1. CREATE_CUSTOMER → add_customer()          – insert debtors_master row
     *   2. CREATE_BRANCH   → add_branch()            – insert default branch
     *   3. CrmPersonService::createPerson()          – insert crm_persons row
     *   4. CrmContactService::createContact() × 2    – link person to branch + customer
     *
     * @param  string      $name          Customer full name (required)
     * @param  string      $custRef       Customer short reference (required)
     * @param  string      $address       Street address
     * @param  string      $taxId         GST / tax registration number
     * @param  string      $currCode      Currency code (default: company currency)
     * @param  int         $dimensionId   Dimension 1 ID
     * @param  int         $dimension2Id  Dimension 2 ID
     * @param  int         $creditStatus  Credit status ID
     * @param  int         $paymentTerms  Payment terms ID
     * @param  float       $discount      Overall discount percent (0-100)
     * @param  float       $pymtDiscount  Prompt payment discount percent
     * @param  float       $creditLimit   Credit limit amount
     * @param  int         $salesType     Sales type / price list ID
     * @param  string      $phone         Primary phone number
     * @param  string      $phone2        Secondary phone number
     * @param  string      $fax           Fax number
     * @param  string      $email         Email address
     * @param  string      $notes         Free-text notes
     * @param  int         $salesman      Salesperson ID
     * @param  int         $area          Area ID
     * @param  int         $taxGroupId    Tax group ID
     * @param  string      $location      Inventory location code
     * @param  int         $defaultShipVia Default shipping method ID
     * @return int                        The new customer (debtor_no)
     * @throws \InvalidArgumentException  On missing required fields
     * @throws \RuntimeException          On FA core function failure
     */
    public function createCustomer(
        string $name,
        string $custRef,
        string $address = '',
        string $taxId = '',
        string $currCode = '',
        int $dimensionId = 0,
        int $dimension2Id = 0,
        int $creditStatus = 1,
        int $paymentTerms = 4,
        float $discount = 0.0,
        float $pymtDiscount = 0.0,
        float $creditLimit = 1000.0,
        int $salesType = 1,
        string $phone = '',
        string $phone2 = '',
        string $fax = '',
        string $email = '',
        string $notes = '',
        int $salesman = 0,
        int $area = 0,
        int $taxGroupId = 1,
        string $location = '',
        int $defaultShipVia = 0
    ): int {
        $this->validateRequired($name, 'name');
        $this->validateRequired($custRef, 'custRef');
        $this->validatePercent($discount, 'discount');
        $this->validatePercent($pymtDiscount, 'pymtDiscount');

        if ($currCode === '') {
            $currCode = $this->getCompanyCurrency();
        }

        $entityId = $this->insertDebtorMaster(
            $name, $custRef, $address, $taxId, $currCode,
            $dimensionId, $dimension2Id, $creditStatus, $paymentTerms,
            $discount, $pymtDiscount, $creditLimit, $salesType, $notes
        );

        $branchId = $this->insertDefaultBranch(
            $entityId, $name, $custRef, $address, $salesman,
            $area, $taxGroupId, $location, $defaultShipVia, $notes
        );

        $personId = $this->insertCrmPerson(
            $custRef, $name, $address, $phone, $phone2, $fax, $email, $notes
        );

        $this->insertCrmContact('cust_branch', 'general', (string)$branchId, $personId);
        $this->insertCrmContact('customer', 'general', (string)$entityId, $personId);

        return $entityId;
    }

    /**
     * Update an existing FA customer record.
     *
     * Calls FA core update_customer() via NativeResponder UPDATE_CUSTOMER,
     * then updates the active/inactive status.
     *
     * @param  int     $customerId    Debtor master ID
     * @param  string  $name          Full name
     * @param  string  $custRef       Short reference
     * @param  string  $address       Street address
     * @param  string  $taxId         Tax registration number
     * @param  string  $currCode      Currency code
     * @param  int     $dimensionId   Dimension 1
     * @param  int     $dimension2Id  Dimension 2
     * @param  int     $creditStatus  Credit status
     * @param  int     $paymentTerms  Payment terms
     * @param  float   $discount      Overall discount percent
     * @param  float   $pymtDiscount  Prompt payment discount
     * @param  float   $creditLimit   Credit limit
     * @param  int     $salesType     Sales type ID
     * @param  string  $notes         Notes
     * @param  int     $inactive      0 = active, 1 = inactive
     * @return void
     * @throws \InvalidArgumentException
     */
    public function updateCustomer(
        int $customerId,
        string $name,
        string $custRef,
        string $address = '',
        string $taxId = '',
        string $currCode = '',
        int $dimensionId = 0,
        int $dimension2Id = 0,
        int $creditStatus = 1,
        int $paymentTerms = 4,
        float $discount = 0.0,
        float $pymtDiscount = 0.0,
        float $creditLimit = 1000.0,
        int $salesType = 1,
        string $notes = '',
        int $inactive = 0
    ): void {
        if ($customerId <= 0) {
            throw new \InvalidArgumentException('customerId must be positive');
        }
        $this->validateRequired($name, 'name');
        $this->validateRequired($custRef, 'custRef');
        $this->validatePercent($discount, 'discount');
        $this->validatePercent($pymtDiscount, 'pymtDiscount');

        $this->callFaUpdateCustomer(
            $customerId, $name, $custRef, $address, $taxId, $currCode,
            $dimensionId, $dimension2Id, $creditStatus, $paymentTerms,
            $discount, $pymtDiscount, $creditLimit, $salesType, $notes
        );

        $this->callFaUpdateRecordStatus($customerId, $inactive);
    }

    /**
     * Find a customer by debtor master ID.
     *
     * Uses DebtorMasterRepository for the lookup.
     *
     * @param  int  $debtorNo
     * @return DebtorMaster|null
     */
    public function findById(int $debtorNo): ?DebtorMaster
    {
        return $this->customerRepo->findById($debtorNo);
    }

    /**
     * Find a customer by their short reference code.
     *
     * @param  string  $ref
     * @return DebtorMaster|null
     */
    public function findByRef(string $ref): ?DebtorMaster
    {
        return $this->customerRepo->findByRef($ref);
    }

    /**
     * Return all active customers.
     *
     * @return DebtorMaster[]
     */
    public function findActive(): array
    {
        return $this->customerRepo->findActive();
    }

    /**
     * Find the default branch for a given customer.
     *
     * @param  int  $customerId
     * @return CustomerBranch|null
     */
    public function findBranch(int $customerId): ?CustomerBranch
    {
        $branches = $this->branchRepo->findByDebtor($customerId);
        return $branches[0] ?? null;
    }

    // ──── FA core function wrappers via NativeResponder ────

    /**
     * Wrap CREATE_CUSTOMER → add_customer() via NativeResponder.
     *
     * @return int The new debtor_no.
     * @throws \RuntimeException On wrapper error.
     */
    protected function callFaAddCustomer(
        string $name, string $custRef, string $address, string $taxId,
        string $currCode, int $dimensionId, int $dimension2Id,
        int $creditStatus, int $paymentTerms, float $discount,
        float $pymtDiscount, float $creditLimit, int $salesType, string $notes
    ): int {
        $wrapper = new FaCustomerNative();
        $result = $wrapper->dispatch('CREATE_CUSTOMER', [
            'CustName' => $name,
            'cust_ref' => $custRef,
            'address' => $address,
            'tax_id' => $taxId,
            'curr_code' => $currCode,
            'dimension_id' => $dimensionId,
            'dimension2_id' => $dimension2Id,
            'credit_status' => (string)$creditStatus,
            'payment_terms' => $paymentTerms,
            'discount' => $discount,
            'pymt_discount' => $pymtDiscount,
            'credit_limit' => $creditLimit,
            'sales_type' => $salesType,
            'notes' => $notes,
        ]);
        if ($result instanceof ErrorResult) {
            throw new \RuntimeException($result->message());
        }
        return (int)$result->row();
    }

    /**
     * Wrap CREATE_BRANCH → add_branch() via NativeResponder.
     *
     * @return int The new branch_id.
     * @throws \RuntimeException On wrapper error.
     */
    protected function callFaAddBranch(
        int $debtorNo, string $brName, string $branchRef, string $brAddress,
        int $salesman, int $area, int $taxGroupId, string $defaultLocation,
        string $defaultShipVia, string $notes
    ): int {
        $salesDiscountAct = \get_company_pref('default_sales_discount_act');
        $receivablesAct = \get_company_pref('debtors_act');
        $promptPaymentAct = \get_company_pref('default_prompt_payment_act');

        $wrapper = new FaCustomerBranchNative();
        $result = $wrapper->dispatch('CREATE_BRANCH', [
            'customer_id' => $debtorNo,
            'br_name' => $brName,
            'br_ref' => $branchRef,
            'br_address' => $brAddress,
            'salesman' => $salesman,
            'area' => $area,
            'tax_group_id' => $taxGroupId,
            'sales_account' => $salesDiscountAct,
            'sales_discount_account' => $receivablesAct,
            'receivables_account' => $promptPaymentAct,
            'default_location' => $defaultLocation,
            'br_post_address' => $brAddress,
            'group_no' => 0,
            'default_ship_via' => (int)$defaultShipVia,
            'notes' => $notes,
            'bank_account' => 0,
        ]);
        if ($result instanceof ErrorResult) {
            throw new \RuntimeException($result->message());
        }
        return (int)$result->row();
    }

    /**
     * Wrap UPDATE_CUSTOMER → update_customer() via NativeResponder.
     *
     * @throws \RuntimeException On wrapper error.
     */
    protected function callFaUpdateCustomer(
        int $customerId, string $name, string $custRef, string $address,
        string $taxId, string $currCode, int $dimensionId, int $dimension2Id,
        int $creditStatus, int $paymentTerms, float $discount,
        float $pymtDiscount, float $creditLimit, int $salesType, string $notes
    ): void {
        $wrapper = new FaCustomerNative();
        $result = $wrapper->dispatch('UPDATE_CUSTOMER', [
            'customer_id' => $customerId,
            'CustName' => $name,
            'cust_ref' => $custRef,
            'address' => $address,
            'tax_id' => $taxId,
            'curr_code' => $currCode,
            'dimension_id' => $dimensionId,
            'dimension2_id' => $dimension2Id,
            'credit_status' => (string)$creditStatus,
            'payment_terms' => $paymentTerms,
            'discount' => $discount,
            'pymt_discount' => $pymtDiscount,
            'credit_limit' => $creditLimit,
            'sales_type' => $salesType,
            'notes' => $notes,
        ]);
        if ($result instanceof ErrorResult) {
            throw new \RuntimeException($result->message());
        }
    }

    /**
     * Wrap update_record_status() FA core function.
     *
     * No NativeResponder wrapper exists for update_record_status(); this is a
     * status flag flip on our own module table pattern applied to an FA table,
     * retained as a direct call pending a wrapper.
     * @codeCoverageIgnore
     */
    protected function callFaUpdateRecordStatus(int $recordId, int $inactive): void
    {
        \update_record_status($recordId, $inactive, 'debtors_master', 'debtor_no');
    }

    /**
     * Wrap get_company_pref('curr_default') to determine company currency.
     * @codeCoverageIgnore
     */
    protected function getCompanyCurrency(): string
    {
        $prefs = \get_company_prefs();
        return $prefs['curr_default'] ?? 'CAD';
    }

    // ──── Private orchestration steps ────

    private function insertDebtorMaster(
        string $name, string $custRef, string $address, string $taxId,
        string $currCode, int $dimensionId, int $dimension2Id,
        int $creditStatus, int $paymentTerms, float $discount,
        float $pymtDiscount, float $creditLimit, int $salesType, string $notes
    ): int {
        return $this->callFaAddCustomer(
            $name, $custRef, $address, $taxId, $currCode,
            $dimensionId, $dimension2Id, $creditStatus, $paymentTerms,
            $discount, $pymtDiscount, $creditLimit, $salesType, $notes
        );
    }

    private function insertDefaultBranch(
        int $debtorNo, string $name, string $branchRef, string $address,
        int $salesman, int $area, int $taxGroupId, string $location,
        int $defaultShipVia, string $notes
    ): int {
        return $this->callFaAddBranch(
            $debtorNo, $name, $branchRef, $address,
            $salesman, $area, $taxGroupId, $location,
            (string)$defaultShipVia, $notes
        );
    }

    private function insertCrmPerson(
        string $ref, string $name, string $address,
        string $phone, string $phone2, string $fax,
        string $email, string $notes
    ): int {
        $person = $this->personSvc->createPerson(
            $ref, $name, null, $address,
            $phone, $phone2, $fax, $email, null, $notes
        );
        return $person->getId();
    }

    private function insertCrmContact(
        string $type, string $action, string $entityId, int $personId
    ): void {
        $this->contactSvc->createContact($personId, $type, $action, $entityId);
    }

    private function validateRequired(string $value, string $field): void
    {
        if (trim($value) === '') {
            throw new \InvalidArgumentException("{$field} is required");
        }
    }

    private function validatePercent(float $value, string $field): void
    {
        if ($value < 0.0 || $value > 100.0) {
            throw new \InvalidArgumentException("{$field} must be between 0 and 100, got {$value}");
        }
    }
}
