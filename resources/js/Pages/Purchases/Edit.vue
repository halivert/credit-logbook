<script setup lang="ts">
import type { CreditCard, Purchase } from "@/types"
import { computed, ref } from "vue"
import { Head, useForm } from "@inertiajs/vue3"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import InputError from "@/Components/InputError.vue"
import InputLabel from "@/Components/InputLabel.vue"
import TextInput from "@/Components/TextInput.vue"
import ShareFields, { type ShareInput } from "@/Components/Purchases/ShareFields.vue"
import { useFormat } from "@/format"
import { evenInstallment } from "@/installments"

const props = defineProps<{
    creditCard: CreditCard
    purchase: Purchase
    baseInstallmentAmount: string | null
    /** The next closing: a purchase still pending may go there */
    maxAppliedOn: string
    /** Names already used for who else pays, to suggest them */
    shareNames: string[]
}>()

const form = useForm({
    concept: props.purchase.concept,
    date: props.purchase.date,
    // Returns are negative, the form edits how much was returned
    amount: Math.abs(Number(props.purchase.amount)).toFixed(2),
    installment_count: props.purchase.installment_count,
    installment_amount: props.baseInstallmentAmount ?? "",
    commission: props.purchase.commission ?? "",
    interest_rate: props.purchase.interest_rate ?? "",
    applied_on: props.purchase.applied_on ?? "",
    shares: (props.purchase.shares ?? []).map(
        (share): ShareInput => ({
            id: share.id,
            name: share.name,
            amount: Number(share.amount).toFixed(2),
            paid: Number(share.paid),
        }),
    ),
})

const { toCurrency } = useFormat()

const shareFields = ref<InstanceType<typeof ShareFields> | null>(null)

const suggestedInstallment = computed(() =>
    evenInstallment(form.amount, form.installment_count),
)

/**
 * The installment is kept as typed: after changing the amount or the months
 * it may no longer match, and nothing would say so.
 */
const loaded = { amount: form.amount, count: String(form.installment_count) }

const installmentMayBeStale = computed(
    () =>
        form.installment_amount !== "" &&
        (form.amount !== loaded.amount ||
            String(form.installment_count) !== loaded.count) &&
        Number(form.installment_amount) !== suggestedInstallment.value,
)

function submit() {
    form.transform(({ shares, ...data }) => ({
        ...data,
        // Returns aren't shared
        ...(props.purchase.is_refund
            ? {}
            : { shares: shares.map(({ paid, auto, ...share }) => share) }),
    })).patch(route("purchases.update", props.purchase))
}
</script>

<template>
    <Head :title="purchase.is_refund ? 'Editar devolución' : 'Editar compra'" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-large sm:text-title text-ink truncate">
                {{ creditCard.name }}
            </h2>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-lg mx-auto px-4 sm:px-6">
                <div class="card is-compact">
                    <form class="space-y-5" @submit.prevent="submit">
                        <h3 class="section-label text-body">
                            {{
                                purchase.is_refund
                                    ? "Editar devolución"
                                    : purchase.is_installment_purchase
                                      ? "Editar compra a meses"
                                      : "Editar compra"
                            }}
                        </h3>

                        <div>
                            <InputLabel for="concept" value="Concepto" />

                            <TextInput
                                id="concept"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="form.concept"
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
                                    purchase.is_refund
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

                        <template v-if="purchase.is_installment_purchase">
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
                                    v-if="installmentMayBeStale"
                                    class="col-span-2 -mt-2 text-small text-warning"
                                >
                                    Cambiaste el importe o los meses y la
                                    mensualidad no se recalcula sola. Bórrala
                                    para usar
                                    {{ toCurrency(suggestedInstallment!) }} al
                                    mes.
                                </p>
                                <p
                                    v-else-if="
                                        suggestedInstallment &&
                                        form.installment_amount === ''
                                    "
                                    class="col-span-2 -mt-2 text-small text-muted"
                                >
                                    Si la dejas vacía:
                                    {{ toCurrency(suggestedInstallment) }} al
                                    mes.
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-x-4">
                                <div class="grid grid-rows-subgrid row-span-3">
                                    <InputLabel for="commission" class="self-end">
                                        Comisión
                                        <span class="text-muted">(opcional)</span>
                                    </InputLabel>

                                    <div class="relative mt-1">
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted text-large"
                                            >$</span
                                        >
                                        <TextInput
                                            id="commission"
                                            type="text"
                                            inputmode="decimal"
                                            class="block w-full pl-8"
                                            v-model="form.commission"
                                        />
                                    </div>

                                    <InputError
                                        class="mt-2"
                                        :message="form.errors.commission"
                                    />
                                </div>

                                <div class="grid grid-rows-subgrid row-span-3">
                                    <InputLabel for="interest_rate" class="self-end">
                                        Tasa anual
                                        <span class="text-muted">(opcional)</span>
                                    </InputLabel>

                                    <div class="relative mt-1">
                                        <TextInput
                                            id="interest_rate"
                                            type="text"
                                            inputmode="decimal"
                                            class="block w-full pr-8"
                                            v-model="form.interest_rate"
                                        />
                                        <span
                                            class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-muted text-large"
                                            >%</span
                                        >
                                    </div>

                                    <InputError
                                        class="mt-2"
                                        :message="form.errors.interest_rate"
                                    />
                                </div>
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
                            v-if="!purchase.is_refund"
                            v-model="form.shares"
                            :amount="form.amount"
                            :names="shareNames"
                            :errors="form.errors"
                        />

                        <div class="flex items-center justify-between gap-4">
                            <!-- Not the main action: a link, away from saving -->
                            <button
                                v-if="!purchase.is_refund && !form.shares.length"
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
