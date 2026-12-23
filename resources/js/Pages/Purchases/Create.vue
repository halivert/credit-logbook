<script setup lang="ts">
import type { CreditCard } from "@/types"
import { computed, ref } from "vue"
import { Head, useForm } from "@inertiajs/vue3"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import InputError from "@/Components/InputError.vue"
import InputLabel from "@/Components/InputLabel.vue"
import TextInput from "@/Components/TextInput.vue"
import ShareFields, { type ShareInput } from "@/Components/Purchases/ShareFields.vue"
import { today, useFormat } from "@/format"
import { evenInstallment } from "@/installments"

const props = defineProps<{
    creditCard: CreditCard
    /** Coming from reconciling a statement: go back there after saving */
    returnTo?: "reconciliation" | null
    defaultDate?: string | null
    defaultKind?: "refund" | null
    /** The next closing: a purchase still pending may go there */
    maxAppliedOn: string
    /** Names already used for who else pays, to suggest them */
    shareNames: string[]
}>()

type Kind = "purchase" | "installments" | "refund"

const kinds: { value: Kind; label: string }[] = [
    { value: "purchase", label: "Compra" },
    { value: "installments", label: "A meses" },
    { value: "refund", label: "Devolución" },
]

const { toCurrency } = useFormat()

const shareFields = ref<InstanceType<typeof ShareFields> | null>(null)


const form = useForm({
    kind: (props.defaultKind ?? "purchase") as Kind,
    concept: "",
    date: props.defaultDate ?? today(),
    amount: "",
    installment_count: "",
    installment_amount: "",
    commission: "",
    applied_on: "",
    shares: [] as ShareInput[],
})

const suggestedInstallment = computed(() =>
    evenInstallment(form.amount, form.installment_count),
)

function submit() {
    form.transform(({ kind, shares, ...data }) => ({
        ...data,
        // Returns aren't shared
        shares: kind === "refund" ? [] : shares.map(({ auto, ...share }) => share),
        is_installment_purchase: kind === "installments",
        is_refund: kind === "refund",
        return_to: props.returnTo ?? undefined,
    })).post(route("credit-cards.purchases.store", props.creditCard))
}
</script>

<template>
    <Head title="Nueva compra" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-large sm:text-title text-ink truncate"
            >
                {{ creditCard.name }}
            </h2>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-lg mx-auto px-4 sm:px-6">
                <div
                    class="card is-compact"
                >
                    <form class="space-y-5" @submit.prevent="submit">
                        <div
                            class="card has-title is-compact"
                            role="radiogroup"
                            aria-labelledby="kind-title"
                        >
                            <p id="kind-title" class="card-title">Tipo</p>

                            <div
                                class="flex flex-col gap-3"
                            >
                                <label
                                    v-for="kind in kinds"
                                    :key="kind.value"
                                    class="text-large"
                                >
                                    <input
                                        type="radio"
                                        class="choice"
                                        name="kind"
                                        :value="kind.value"
                                        v-model="form.kind"
                                    />
                                    <span>{{ kind.label }}</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <InputLabel for="concept" value="Concepto" />

                            <TextInput
                                id="concept"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="form.concept"
                                :placeholder="
                                    form.kind === 'refund'
                                        ? 'Ej. Devolución Amazon'
                                        : 'Ej. Súper, gasolina'
                                "
                                required
                                autofocus
                            />

                            <InputError
                                class="mt-2"
                                :message="form.errors.concept"
                            />
                        </div>

                        <div>
                            <InputLabel
                                for="amount"
                                :value="
                                    form.kind === 'refund'
                                        ? 'Te devuelven'
                                        : 'Importe'
                                "
                            />

                            <div class="relative mt-1">
                                <span
                                    class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted text-large"
                                    >$</span
                                >
                                <TextInput
                                    id="amount"
                                    type="text"
                                    inputmode="decimal"
                                    min="0.01"
                                    class="block w-full pl-8"
                                    v-model="form.amount"
                                    required
                                />
                            </div>

                            <InputError
                                class="mt-2"
                                :message="form.errors.amount"
                            />
                        </div>

                        <template v-if="form.kind === 'installments'">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <InputLabel
                                        for="installment_count"
                                        value="Meses"
                                    />

                                    <TextInput
                                        id="installment_count"
                                        type="number"
                                        inputmode="numeric"
                                        min="1"
                                        max="60"
                                        class="mt-1 block w-full"
                                        v-model="form.installment_count"
                                        required
                                    />

                                    <InputError
                                        class="mt-2"
                                        :message="form.errors.installment_count"
                                    />
                                </div>

                                <div>
                                    <InputLabel
                                        for="installment_amount"
                                        value="Mensualidad"
                                    />

                                    <div class="relative mt-1">
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted text-large"
                                            >$</span
                                        >
                                        <TextInput
                                            id="installment_amount"
                                            type="text"
                                            inputmode="decimal"
                                            min="0.01"
                                            class="block w-full pl-8"
                                            v-model="form.installment_amount"
                                            :placeholder="
                                                suggestedInstallment?.toFixed(2)
                                            "
                                        />
                                    </div>

                                    <InputError
                                        class="mt-2"
                                        :message="form.errors.installment_amount"
                                    />
                                </div>

                                <p
                                    v-if="suggestedInstallment"
                                    class="col-span-2 -mt-2 text-small text-muted"
                                >
                                    Si la dejas vacía:
                                    {{ toCurrency(suggestedInstallment) }} al
                                    mes.
                                </p>
                            </div>

                            <div>
                                <InputLabel for="commission">
                                    Comisión por apertura
                                    <span
                                        class="font-normal text-muted"
                                        >(opcional)</span
                                    >
                                </InputLabel>

                                <div class="relative mt-1 w-1/2 pr-2">
                                    <span
                                        class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted text-large"
                                        >$</span
                                    >
                                    <TextInput
                                        id="commission"
                                        type="text"
                                        inputmode="decimal"
                                        min="0"
                                        class="block w-full pl-8"
                                        v-model="form.commission"
                                    />
                                </div>

                                <InputError
                                    class="mt-2"
                                    :message="form.errors.commission"
                                />
                            </div>
                        </template>

                        <!-- Usually the same day: after the amount, above when the bank applied it. One
                             column: two dates don't fit side by side in the card -->
                        <div class="space-y-5">
                            <div>
                                <InputLabel for="date" value="Fecha" />

                                <TextInput
                                    id="date"
                                    type="date"
                                    class="mt-1 block w-full"
                                    v-model="form.date"
                                    required
                                />

                                <InputError
                                    class="mt-2"
                                    :message="form.errors.date"
                                />
                            </div>

                            <div>
                                <InputLabel for="applied_on">
                                    Fecha de aplicación
                                    <span class="text-muted">(opcional)</span>
                                </InputLabel>

                                <TextInput
                                    id="applied_on"
                                    type="date"
                                    class="mt-1 block w-full"
                                    :min="form.date"
                                    :max="maxAppliedOn"
                                    v-model="form.applied_on"
                                />

                                <p class="mt-1 text-small text-muted">
                                    Cuando el banco la carga después de la fecha
                                    de compra. ¿El banco todavía la tiene
                                    pendiente? Pon la fecha en que esperas que la
                                    aplique; corrígela cuando la veas aplicada.
                                </p>

                                <InputError
                                    class="mt-2"
                                    :message="form.errors.applied_on"
                                />
                            </div>
                        </div>

                        <ShareFields
                            ref="shareFields"
                            v-if="form.kind !== 'refund'"
                            v-model="form.shares"
                            :amount="form.amount"
                            :names="shareNames"
                            :errors="form.errors"
                        />

                        <p
                            v-if="form.kind === 'refund'"
                            class="text-small text-muted"
                        >
                            Se abona a la tarjeta: baja tu saldo y libera
                            crédito.
                        </p>

                        <div class="flex items-center justify-between gap-4">
                            <!-- Not the main action: a link, away from saving -->
                            <button
                                v-if="form.kind !== 'refund' && !form.shares.length"
                                type="button"
                                class="link text-small"
                                @click="shareFields?.add()"
                            >
                                Asignar quién paga
                            </button>
                            <span v-else />

                            <PrimaryButton
                                type="submit"
                                :disabled="form.processing"
                                >Guardar</PrimaryButton
                            >
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
