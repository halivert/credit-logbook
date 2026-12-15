/**
 * Importing a statement: the person gives their PDF and these instructions
 * to their own AI assistant and pastes back the CSV it writes. The text is
 * parsed and checked here; only the rows they keep go to the server, which
 * checks them again.
 */

export const PROMPT_VERSION = 1

export const HEADER = [
    "tipo",
    "fecha",
    "fecha_cargo",
    "concepto",
    "monto",
    "mensualidad",
    "mensualidades",
    "pago_mensual",
] as const

export const PROMPT = `Instrucciones de Bitácora de crédito (v${PROMPT_VERSION}) para leer un estado de cuenta de tarjeta de crédito.

Del estado de cuenta adjunto, responde ÚNICAMENTE con un bloque CSV, sin texto antes ni después, con este encabezado exacto:

${HEADER.join(",")}

Reglas:
1. La primera fila es el corte: tipo "corte", fecha = fecha de corte, monto = "pago para no generar intereses". Deja vacías las demás columnas.
2. Después, una fila por cada movimiento del periodo, con uno de estos tipos:
   - compra: un cargo de un comercio.
   - devolucion: un abono o reembolso de un comercio.
   - pago: un pago a la tarjeta.
   - cargo: intereses, comisiones, IVA, seguros y otros cargos del banco. Una bonificación del banco va como cargo con monto negativo.
   - meses: cada compra a meses (con o sin intereses) que tenga mensualidad en este corte, normalmente en la sección de compras diferidas o a meses.
3. Fechas en formato AAAA-MM-DD. fecha = fecha de la operación. fecha_cargo = fecha de cargo o de aplicación, solo si el estado la muestra y es distinta; si no, vacía.
4. monto en pesos mexicanos, positivo, con punto decimal, sin signo de pesos ni separador de miles (ejemplo: 1234.50). En compras en otra moneda usa el monto en pesos.
5. En meses: fecha = fecha de la compra original, monto = monto original de la compra, mensualidad = número de la mensualidad de este corte (el 3 de "3 de 12"), mensualidades = total de mensualidades (el 12), pago_mensual = monto de la mensualidad. En los demás tipos deja vacías esas tres columnas.
6. Si una compra se pasó a meses, inclúyela solo como meses, no también como compra.
7. Incluye los movimientos de las tarjetas adicionales; si el estado muestra su terminación, agrégala al final del concepto.
8. concepto: la descripción tal como aparece en el estado. Si tiene comas, enciérralo entre comillas dobles.
9. No incluyas saldos, totales, resúmenes ni movimientos de otros periodos. No inventes datos: si algo no aparece, deja la columna vacía.`

/** More than any real statement: a pasted book is rejected, not parsed */
export const MAX_TEXT_LENGTH = 200_000

export const MAX_ROWS = 500

export type RowKind = "purchase" | "refund" | "installments" | "fee" | "payment"

export type ImportRow = {
    /** Line of the pasted text, to point at it */
    line: number
    kind: RowKind
    date: string
    appliedOn: string | null
    concept: string
    /** "1234.50": positive except a fee that's a bonificación */
    amount: string
    installmentNumber: number | null
    installmentCount: number | null
    installmentAmount: string | null
}

export type ParsedStatement = {
    closingDate: string | null
    toAvoidInterest: string | null
    rows: ImportRow[]
    errors: { line: number | null; message: string }[]
}

const KINDS: Record<string, RowKind | "closing"> = {
    corte: "closing",
    compra: "purchase",
    devolucion: "refund",
    meses: "installments",
    cargo: "fee",
    pago: "payment",
}

export function parseStatement(text: string): ParsedStatement {
    const result: ParsedStatement = {
        closingDate: null,
        toAvoidInterest: null,
        rows: [],
        errors: [],
    }

    if (text.length > MAX_TEXT_LENGTH) {
        result.errors.push({ line: null, message: "El texto es demasiado largo para un estado de cuenta." })
        return result
    }

    const records = parseCsv(text)
    const headerIndex = records.findIndex(({ cells }) =>
        cells.map(normalizeName).includes("tipo"),
    )

    if (headerIndex === -1) {
        result.errors.push({
            line: null,
            message: `No encontré el encabezado (${HEADER.join(",")}). Copia las instrucciones de nuevo y pide solo el CSV.`,
        })
        return result
    }

    const header = records[headerIndex].cells.map(normalizeName)
    const missing = HEADER.filter((name) => !header.includes(name))

    if (missing.length) {
        result.errors.push({
            line: records[headerIndex].line,
            message: `Al encabezado le faltan columnas: ${missing.join(", ")}. Copia las instrucciones de nuevo.`,
        })
        return result
    }

    for (const { line, cells } of records.slice(headerIndex + 1)) {
        const get = (name: (typeof HEADER)[number]) => (cells[header.indexOf(name)] ?? "").trim()

        // A repeated header, when the assistant splits its answer
        if (normalizeName(get("tipo")) === "tipo") continue

        const error = (message: string) => result.errors.push({ line, message })
        const kind = KINDS[normalizeName(get("tipo"))]

        if (!kind) {
            error(`Tipo desconocido: "${get("tipo")}".`)
            continue
        }

        const date = toDate(get("fecha"))
        if (!date) {
            error(`Fecha no válida: "${get("fecha")}".`)
            continue
        }

        const amount = toAmount(get("monto"))

        if (kind === "closing") {
            if (result.closingDate) {
                error("Hay más de una fila de corte: importa un estado de cuenta a la vez.")
                continue
            }
            result.closingDate = date
            // Nothing to pay is fine; a missing amount only skips the comparison
            result.toAvoidInterest = amount === null ? null : absolute(amount)
            continue
        }

        if (amount === null || Number(amount) === 0) {
            error(`Monto no válido: "${get("monto")}".`)
            continue
        }

        if (Number(amount) < 0 && kind !== "fee" && kind !== "refund") {
            error("El monto debe ser positivo.")
            continue
        }

        const appliedOn = get("fecha_cargo") ? toDate(get("fecha_cargo")) : null
        if (get("fecha_cargo") && !appliedOn) {
            error(`Fecha de cargo no válida: "${get("fecha_cargo")}".`)
            continue
        }

        const concept = get("concepto").replace(/\s+/g, " ").slice(0, 255)
        if (!concept) {
            error("Falta el concepto.")
            continue
        }

        const row: ImportRow = {
            line,
            kind,
            date,
            appliedOn: appliedOn && appliedOn > date ? appliedOn : null,
            concept,
            amount: kind === "fee" ? amount : absolute(amount),
            installmentNumber: null,
            installmentCount: null,
            installmentAmount: null,
        }

        if (kind === "installments") {
            const number = toInteger(get("mensualidad"))
            const count = toInteger(get("mensualidades"))
            const installment = get("pago_mensual") ? toAmount(get("pago_mensual")) : null

            if (!number || !count || number > count) {
                error(`Mensualidad no válida: "${get("mensualidad")} de ${get("mensualidades")}".`)
                continue
            }
            if (get("pago_mensual") && installment === null) {
                error(`Pago mensual no válido: "${get("pago_mensual")}".`)
                continue
            }

            row.installmentNumber = number
            row.installmentCount = count
            row.installmentAmount = installment === null ? null : absolute(installment)
        }

        result.rows.push(row)
    }

    if (!result.closingDate) {
        result.errors.push({ line: null, message: "Falta la fila del corte (tipo \"corte\" con la fecha de corte)." })
    }

    if (result.rows.length > MAX_ROWS) {
        result.errors.push({ line: null, message: `Son más de ${MAX_ROWS} movimientos: importa un estado de cuenta a la vez.` })
    }

    return result
}

/**
 * Minimal RFC 4180: quoted fields may have commas, quotes ("") and line
 * breaks. Blank lines, code fences and # comments are skipped.
 */
export function parseCsv(text: string): { line: number; cells: string[] }[] {
    const records: { line: number; cells: string[] }[] = []
    let cells: string[] = []
    let cell = ""
    let quoted = false
    let line = 1
    let recordLine = 1

    const endRecord = () => {
        cells.push(cell)
        const first = cells[0].trim()
        const blank = cells.every((value) => value.trim() === "")

        if (!blank && !first.startsWith("```") && !first.startsWith("#")) {
            records.push({ line: recordLine, cells })
        }

        cells = []
        cell = ""
    }

    const source = text.replace(/\r\n?/g, "\n")

    for (let i = 0; i < source.length; i++) {
        const char = source[i]

        if (quoted) {
            if (char === '"' && source[i + 1] === '"') {
                cell += '"'
                i++
            } else if (char === '"') {
                quoted = false
            } else {
                if (char === "\n") line++
                cell += char
            }
        } else if (char === '"' && cell.trim() === "") {
            cell = ""
            quoted = true
        } else if (char === ",") {
            cells.push(cell)
            cell = ""
        } else if (char === "\n") {
            endRecord()
            line++
            recordLine = line
        } else {
            cell += char
        }
    }

    endRecord()

    return records
}

function normalizeName(value: string): string {
    return value
        .trim()
        .toLowerCase()
        .normalize("NFD")
        .replace(/[̀-ͯ]/g, "")
}

/** "2026-11-20", or "20/11/2026" as Mexican statements print them */
function toDate(value: string): string | null {
    const iso = value.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/)
    const dmy = value.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/)
    const [year, month, day] = iso
        ? [iso[1], iso[2], iso[3]]
        : dmy
          ? [dmy[3], dmy[2], dmy[1]]
          : []

    if (!year) return null

    const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)))

    if (date.getUTCMonth() !== Number(month) - 1 || date.getUTCDate() !== Number(day)) {
        return null
    }

    return date.toISOString().slice(0, 10)
}

/** "1,234.50", "$1234.5" or "-35" to "1234.50"; null if it's anything else */
function toAmount(value: string): string | null {
    let amount = value.replace(/[$\s]/g, "").replace(/^\((.*)\)$/, "-$1")

    if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(amount)) {
        amount = amount.replace(/,/g, "")
    }

    if (!/^-?\d+(\.\d{1,2})?$/.test(amount)) return null

    return Number(amount).toFixed(2)
}

function absolute(amount: string): string {
    return amount.replace(/^-/, "")
}

function toInteger(value: string): number | null {
    return /^\d+$/.test(value) ? Number(value) : null
}

const DAY = 24 * 60 * 60 * 1000

function daysApart(a: string, b: string): number {
    return Math.abs(new Date(a).getTime() - new Date(b).getTime()) / DAY
}

export type Existing = {
    purchases: {
        date: string
        applied_on: string | null
        amount: number
        installment_count: number | null
    }[]
    adjustments: { date: string; amount: number }[]
}

/**
 * Whether each row seems to be already in the logbook: same amount and kind,
 * a few days apart at most. Each record matches one row only, so two equal
 * purchases on the same day are told apart.
 */
export function findDuplicates(rows: ImportRow[], existing: Existing): boolean[] {
    const used = new Set<object>()
    const toCents = (amount: number | string) => Math.round(Number(amount) * 100)

    return rows.map((row) => {
        const cents = toCents(row.amount) * (row.kind === "refund" ? -1 : 1)
        const days = [row.date, row.appliedOn].filter((day): day is string => !!day)

        const near = (date: string, appliedOn: string | null, within: number) =>
            [date, appliedOn]
                .filter((day): day is string => !!day)
                .some((day) => days.some((rowDay) => daysApart(day, rowDay) <= within))

        const candidates: object[] =
            row.kind === "fee"
                ? existing.adjustments.filter(
                      (adjustment) =>
                          toCents(adjustment.amount) === cents && near(adjustment.date, null, 5),
                  )
                : row.kind === "payment"
                  ? []
                  : existing.purchases.filter((purchase) =>
                        row.kind === "installments"
                            ? purchase.installment_count === row.installmentCount &&
                              toCents(purchase.amount) === cents &&
                              near(purchase.date, purchase.applied_on, 5)
                            : !purchase.installment_count &&
                              toCents(purchase.amount) === cents &&
                              near(purchase.date, purchase.applied_on, 3),
                    )

        const match = candidates.find((candidate) => !used.has(candidate))

        if (match) used.add(match)

        return !!match
    })
}
