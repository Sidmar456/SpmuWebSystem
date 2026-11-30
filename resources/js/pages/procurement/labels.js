// Labels for app/Modules/Procurement/InquiryStatus.php and Availability.php.
export const INQUIRY_STATUS = {
    pending: 'Waiting for answer',
    answered: 'Answered',
};

export const AVAILABILITY = {
    available: ['Available', 'In stock. Request it from Stocks.'],
    not_available: ['Not available', 'None in stock. You may prepare a purchase request.'],
};

export const PR_STATUS = {
    submitted: 'In process',
    returned: 'Returned for corrections',
    ordered: 'PO signed',
    delivered: 'Delivered',
    inspected: 'Inspected (IAR)',
    issued: 'Issued',
};

/** Mode of procurement the BAC sets when it validates the PR (app/Modules/Procurement/ProcurementMode.php). */
export const PROCUREMENT_MODE = {
    svp: ['Shopping (SVP)', 'Small value: at least 3 quotations'],
    bidding: ['Public bidding', 'Bids opened by the BAC'],
};

/**
 * Office steps, in order (app/Modules/Procurement/PrStep.php).
 * [step, label, who records it, extra fields [name, label, type], canReturn, office lane in PR.jpg]
 */
export const PR_STEPS = [
    ['twg_verified', 'TWG verified', 'admin', [], true, 'TWG'],
    ['series_assigned', 'PR series no. assigned', 'admin', [['series_no', 'PR series no.', 'text']], true, 'Procurement'],
    ['bac_validated', 'BAC validated', 'validator', [], true, 'BAC'],
    ['quotes_evaluated', 'Quotations evaluated (AOQ)', 'admin', [], false, 'Supply Office'],
    ['award_recommended', 'Award recommended', 'validator', [], true, 'BAC'],
    ['award_approved', 'Award approved (President)', 'admin', [], true, 'OP'],
    ['contract_prepared', 'Contract prepared', 'admin', [], false, 'Procurement'],
    ['burs_certified', 'BURS certified', 'admin', [['burs_no', 'BURS no.', 'text']], false, 'Budget'],
    ['funds_certified', 'Funds certified', 'admin', [], false, 'Accounting'],
    ['contract_approved', 'Contract approved', 'admin', [], false, 'OP'],
    ['po_signed', 'PO signed by supplier', 'admin', [['po_no', 'PO no.', 'text']], false, 'Procurement'],
];
