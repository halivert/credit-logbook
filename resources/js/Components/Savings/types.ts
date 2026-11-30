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
}

export type SavingCard = {
    id: string
    name: string
    closing_date: DateString
    due_date?: DateString
    to_avoid_interest?: Money
    charges: SavingCharge[]
}
