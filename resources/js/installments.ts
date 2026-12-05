/**
 * What the bank usually charges: the amount split evenly, rounded up. The
 * server uses the same split when the installment is left empty.
 */
export function evenInstallment(amount: unknown, count: unknown): number | null {
    const total = Number(amount)
    const months = Number(count)

    if (!total || !months) return null

    // Rounded to 6 decimals first so float noise doesn't add a cent
    return Math.ceil(Number(((total * 100) / months).toFixed(6))) / 100
}
