<script setup lang="ts">
import type { CreditCard } from "@/types"
import { computed, ref } from "vue"
import { Head, Link, useForm } from "@inertiajs/vue3"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import InputError from "@/Components/InputError.vue"
import InputLabel from "@/Components/InputLabel.vue"
import { useFormat } from "@/format"
import {
    type Existing,
    type ImportRow,
    type ParsedStatement,
    findDuplicates,
    parseStatement,
    PROMPT,
} from "@/statementImport"

const props = defineProps<{
    creditCard: CreditCard
    existing: Existing
}>()

const { toCurrency, toShortDate } = useFormat()

const copied = ref(false)

async function copyPrompt() {
    await navigator.clipboard.writeText(PROMPT)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
}

const text = ref("")
const parsed = ref<ParsedStatement | null>(null)

type ReviewRow = ImportRow & { keep: boolean; duplicate: boolean }

const rows = ref<ReviewRow[]>([])

function review() {
    form.clearErrors()
    parsed.value = parseStatement(text.value)

    const duplicates = findDuplicates(parsed.value.rows, props.existing)

    rows.value = parsed.value.rows.map((row, index) => ({
        ...row,
        duplicate: duplicates[index],
        // Payments are recorded on their own; what's already there stays out
        keep: row.kind !== "payment" && !duplicates[index],
    }))
}

function startOver() {
    parsed.value = null
    rows.value = []
    form.clearErrors()
}

const kept = computed(() => rows.value.filter((row) => row.keep))

const labels: Record<ImportRow["kind"], string> = {
    purchase: "Compra",
    refund: "Devolución",
    installments: "A meses",
    fee: "Cargo del banco",
    payment: "Pago",
}

/** What reaches the server: only the kept rows, as the purchase form names them */
type FormRow = {
    kind: ImportRow["kind"]
    date: string
    applied_on: string | null
    concept: string
    amount: string
    installment_number: number | null
    installment_count: number | null
    installment_amount: string | null
}

const form = useForm({
    closing_date: "",
    to_avoid_interest: null as string | null,
    rows: [] as FormRow[],
})

function submit() {
    if (!parsed.value) return

    form.closing_date = parsed.value.closingDate ?? ""
    form.to_avoid_interest = parsed.value.toAvoidInterest
    form.rows = kept.value.map((row) => ({
        kind: row.kind,
        date: row.date,
        applied_on: row.appliedOn,
        concept: row.concept,
        amount: row.amount,
        installment_number: row.installmentNumber,
        installment_count: row.installmentCount,
        installment_amount: row.installmentAmount,
    }))

    form.post(route("credit-cards.statement-import.store", props.creditCard))
}

/** The server's errors point at the position among the kept rows */
function rowErrors(row: ReviewRow): string[] {
    const index = kept.value.indexOf(row)
    if (index === -1) return []

    const errors = form.errors as Record<string, string>

    return Object.keys(errors)
        .filter((key) => key.startsWith(`rows.${index}.`))
        .map((key) => errors[key])
}

function signed(row: ReviewRow): string {
    const amount = Number(row.amount)
    const credit = row.kind === "refund" || row.kind === "payment" || amount < 0

    return (credit ? "−" : "") + toCurrency(Math.abs(amount))
}
</script>

<template>
    <Head :title="`Importar estado de cuenta · ${creditCard.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-large sm:text-title text-ink truncate">
                <Link
                    :href="route('credit-cards.show', creditCard)"
                    class="hover:underline"
                    >{{ creditCard.name }}</Link
                >
                <span class="text-muted"> · Importar estado de cuenta</span>
            </h2>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-2xl mx-auto px-4 sm:px-6 space-y-6">
                <template v-if="!parsed || parsed.errors.length">
                    <section class="card space-y-4 reading">
                        <h3 class="section-label text-small">
                            1. Copia las instrucciones
                        </h3>
                        <p class="text-small">
                            Abre tu asistente de IA (ChatGPT, Claude, Gemini…),
                            adjunta el PDF de tu estado de cuenta y pega estas
                            instrucciones. Te responderá con una tabla en
                            texto.
                        </p>
                        <p class="text-note text-muted">
                            Tu PDF no pasa por la bitácora: solo los
                            movimientos que revises abajo. Tu asistente sí lo
                            ve completo.
                        </p>
                        <div class="actions">
                            <button type="button" class="btn" @click="copyPrompt">
                                {{ copied ? "¡Copiadas!" : "Copiar instrucciones" }}
                            </button>
                        </div>
                        <details class="text-note text-muted">
                            <summary class="cursor-pointer">Ver instrucciones</summary>
                            <pre class="mt-2 whitespace-pre-wrap font-mono">{{ PROMPT }}</pre>
                        </details>
                    </section>

                    <form class="card space-y-4" @submit.prevent="review">
                        <h3 class="section-label text-small">
                            2. Pega la respuesta
                        </h3>
                        <div>
                            <InputLabel for="csv" value="Respuesta de tu asistente" class="sr-only" />
                            <textarea
                                id="csv"
                                v-model="text"
                                rows="10"
                                class="input block w-full font-mono text-note"
                                placeholder="tipo,fecha,fecha_cargo,concepto,monto,mensualidad,mensualidades,pago_mensual"
                                spellcheck="false"
                                required
                            />
                        </div>

                        <div
                            v-if="parsed?.errors.length"
                            class="notice is-warning space-y-1 text-small"
                        >
                            <p class="font-semibold">Revisa la respuesta</p>
                            <ul class="list-disc pl-5">
                                <li v-for="(error, index) in parsed.errors" :key="index">
                                    <span v-if="error.line">Línea {{ error.line }}: </span>{{ error.message }}
                                </li>
                            </ul>
                            <p class="text-note">
                                Puedes corregir el texto aquí mismo o pedirle a tu
                                asistente que lo arregle.
                            </p>
                        </div>

                        <PrimaryButton :disabled="!text.trim()">Revisar</PrimaryButton>
                    </form>
                </template>

                <template v-else>
                    <section class="card space-y-1">
                        <p class="text-small">
                            Corte del
                            <strong>{{ toShortDate(parsed.closingDate!) }}</strong>
                        </p>
                        <p v-if="parsed.toAvoidInterest !== null" class="text-small">
                            Pago para no generar intereses:
                            <strong>{{ toCurrency(Number(parsed.toAvoidInterest)) }}</strong>
                        </p>
                        <p class="text-note text-muted">
                            Se guarda para conciliar ese corte.
                        </p>
                        <InputError :message="form.errors.closing_date" />
                        <InputError :message="form.errors.to_avoid_interest" />
                        <InputError :message="form.errors.rows" />
                    </section>

                    <section>
                        <h3 class="mb-3 section-label text-small">
                            3. Elige qué importar
                        </h3>
                        <ul v-if="rows.length" class="card is-list text-small">
                            <li
                                v-for="(row, index) in rows"
                                :key="index"
                                class="flex items-start gap-3 py-3"
                                :class="{ 'opacity-60': !row.keep }"
                            >
                                <input
                                    v-if="row.kind !== 'payment'"
                                    v-model="row.keep"
                                    type="checkbox"
                                    class="checkbox mt-1"
                                    :aria-label="`Importar ${row.concept}`"
                                />
                                <span v-else class="w-4 shrink-0" />

                                <div class="min-w-0 flex-1 space-y-1">
                                    <input
                                        v-model="row.concept"
                                        type="text"
                                        maxlength="255"
                                        class="input block w-full text-small"
                                        :disabled="!row.keep"
                                        :aria-label="`Concepto de la línea ${row.line}`"
                                    />
                                    <p class="text-note text-muted">
                                        {{ labels[row.kind] }} ·
                                        {{ toShortDate(row.date) }}
                                        <template v-if="row.appliedOn">
                                            · aplicada el {{ toShortDate(row.appliedOn) }}
                                        </template>
                                        <template v-if="row.kind === 'installments'">
                                            · mensualidad {{ row.installmentNumber }} de
                                            {{ row.installmentCount }}
                                            <template v-if="row.installmentAmount">
                                                de {{ toCurrency(Number(row.installmentAmount)) }}
                                            </template>
                                        </template>
                                    </p>
                                    <p v-if="row.duplicate" class="text-note text-warning">
                                        Parece que ya la tienes registrada.
                                    </p>
                                    <p v-if="row.kind === 'payment'" class="text-note text-muted">
                                        Los pagos no se importan: regístralo con
                                        "Registrar pago" si te falta.
                                    </p>
                                    <InputError
                                        v-for="(error, errorIndex) in rowErrors(row)"
                                        :key="errorIndex"
                                        :message="error"
                                    />
                                </div>

                                <p
                                    class="shrink-0"
                                    :class="{ 'text-success': row.kind === 'refund' || Number(row.amount) < 0 }"
                                >
                                    {{ signed(row) }}
                                    <span v-if="row.kind === 'installments'" class="block text-note text-muted text-right">
                                        total
                                    </span>
                                </p>
                            </li>
                        </ul>
                        <p v-else class="card is-empty text-center text-small text-muted">
                            La respuesta no tiene movimientos, solo el corte.
                        </p>
                    </section>

                    <div class="actions">
                        <PrimaryButton
                            type="button"
                            :disabled="form.processing || (!kept.length && parsed.toAvoidInterest === null)"
                            @click="submit"
                        >
                            {{
                                kept.length
                                    ? `Importar ${kept.length} ${kept.length === 1 ? "movimiento" : "movimientos"}`
                                    : "Guardar solo el corte"
                            }}
                        </PrimaryButton>
                        <button type="button" class="btn" @click="startOver">
                            Volver a pegar
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
