/** Office code from the office name: "College of Information and Computing Sciences" gives "CICS". */
export function officeCode(office) {
    // shortcut: initials of capitalized words; two offices with the same initials get the same code. Add a code column to offices if that happens.
    const code = (office || '').split(/\s+/).filter((w) => /^[A-Z]/.test(w)).map((w) => w[0]).join('');
    return code || 'GEN';
}

/** Claim code the requester shows at the Supply Office: office code plus request number, e.g. CICS-RIS-2026-0001. */
export const claimCode = (request) => `${officeCode(request.office || request.user?.office)}-${request.request_no}`;
