import type { DateString, Money } from "@/types"

/** What a purchase charges at a closing, and how much of it is saved */
export type SavingCharge = {
    purchase_id: string
    closing_date: DateString
    date: DateString
    concept: string
    kind: "purchase" | "refund" | "installment"
    amount: Money
    saved: Money
    /** On the list to put back, where it was charged */
    card_name?: string
    /** Its card is over the plan's limit: seen, not marked */
    read_only?: boolean
    /** Who still owes their part of it */
    who?: string | null
}

/** Taken from the savings pockets without a card charge */
export type Replenishment = {
    id: string
    date: DateString
    concept: string
    /** Who pays it back; empty is the default */
    name: string | null
    amount: Money
    repaid: Money
}

/** Put back in full, kept as history: it can still be unticked */
export type Replenished =
    | (SavingCharge & { repaid_at: DateString })
    | (Replenishment & { repaid_at: DateString })

export type SavingCard = {
    id: string
    name: string
    /** Over the plan's limit: seen, not marked */
    read_only: boolean
    /** The latest closing, while it isn't paid */
    owed: {
        closing_date: DateString
        due_date: DateString
        to_avoid_interest: Money
    } | null
    next_closing_date: DateString
    /** What's still to pay: the owed closing's charges, then the next's */
    charges: SavingCharge[]
}

/** A savings pocket at the bank and how much it has now */
export type Pocket = {
    id: string
    name: string
    balance: Money
    /** The part of each payment it pays, 0 to 1 */
    share: number
}

/** Someone's part of a purchase and how much of it they paid so far */
export type ShareRow = {
    id: string
    /**
     * A part of a purchase, what was taken from the pockets for them, or an
     * installment of what they pay all of (its id is the purchase's)
     */
    kind: "share" | "replenishment" | "charge"
    /** An installment's closing: it's marked in Guardado */
    closing_date: DateString | null
    name: string
    concept: string
    date: DateString
    card_name: string | null
    read_only: boolean
    amount: Money
    paid: Money
}

/** Who pays part of the purchases and how much they still owe */
export type PersonOwed = {
    name: string
    owed: Money
    /** Not paid in full yet, oldest first */
    shares: ShareRow[]
}
