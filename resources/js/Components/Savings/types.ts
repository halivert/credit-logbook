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
}

/** Taken from the savings pockets without a card charge */
export type Replenishment = {
    id: string
    date: DateString
    concept: string
    amount: Money
    repaid: Money
}

export type SavingCard = {
    id: string
    name: string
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
