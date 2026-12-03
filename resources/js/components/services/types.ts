export type Option = { value: string; label: string };

/** A service's details as the form holds them: plain values, lists of lines, or label/value pairs. */
export type ServiceDetailsValues = Record<
    string,
    | string
    | number
    | boolean
    | null
    | string[]
    | Array<{ key: string; value: string }>
>;

/** What ServiceFormOptions sends for the service form. */
export type ServiceFormOptions = {
    kinds: App.Data.ServiceKindData[];
    types: App.Data.ServiceTypeOptionData[];
    statuses: Option[];
    managedBy: Option[];
    cycles: Option[];
    suppliers: Array<{ id: number; name: string }>;
    hostingServices: Array<{ id: number; name: string }>;
    contracts: Array<{
        id: number;
        name: string;
        cycleLabel: string;
        amountFormatted: string;
    }>;
    canCreateContract: boolean;
};

export type Transition = { value: string; label: string; needsReason: boolean };

/** A contract that pays for a service, as its billing panel shows it. */
export type ServiceBillingRow = {
    contractId: number;
    name: string;
    cycleLabel: string;
    statusLabel: string;
    status: string;
    current: boolean;
    soleService: boolean;
    lines: string | null;
    amountCents: number | null;
    amountFormatted: string | null;
    paidThrough: string | null;
    nextDueOn: string | null;
    url: string | null;
};

export type ServiceCost = {
    rows: Array<{
        supplierName: string;
        description: string;
        amountFormatted: string;
        cycleLabel: string;
        url: string | null;
    }>;
    yearlyCents: number;
    yearlyFormatted: string;
};
