<script setup lang="ts">
import type { SavingCharge } from "./types"
import { computed, ref } from "vue"
import { today, useFormat } from "@/format"
import ChargeRow from "./ChargeRow.vue"
import TourSteps, { type TourStep } from "@/Components/Tour/TourSteps.vue"

/**
 * How Guardado works, on an example: fixed numbers that already add up the
 * way the server computes them.
 */

const { toCurrency } = useFormat()

function day(offset: number): string {
    const [y, m, d] = today().split("-").map(Number)

    return new Date(Date.UTC(y, m - 1, d + offset)).toISOString().slice(0, 10)
}

const CLOSING = day(-5)
const NEXT_CLOSING = day(25)

function charge(
    concept: string,
    date: string,
    amount: number,
    saved = 0,
    closing = CLOSING,
): SavingCharge {
    return {
        purchase_id: concept,
        closing_date: closing,
        date,
        concept,
        kind: concept === "Laptop" ? "installment" : "purchase",
        amount,
        saved,
    }
}

const restaurant = charge("Restaurante", day(-2), 650, 0, NEXT_CLOSING)

type Step = TourStep & {
    /** Still to pay on the card */
    charges: SavingCharge[]
    /** Owed to the pockets: past charges and what's taken by hand */
    replenish: SavingCharge[]
    repaid: SavingCharge[]
}

const steps: Step[] = [
    {
        label: "Marcas",
        title: "Marcas lo que ya apartaste",
        text: "Cuando pasas el dinero de una compra a tus apartados, la marcas. Arriba ves cuánto te falta para pagar la tarjeta.",
        charges: [
            charge("Súper", day(-20), 1240.5, 1240.5),
            charge("Gasolina", day(-15), 800, 800),
            charge("Laptop", day(-40), 1000),
            restaurant,
        ],
        replenish: [],
        repaid: [],
    },
    {
        label: "Parcial",
        title: "O solo una parte",
        text: "Si apartaste solo una parte, usa \"Parcial\": la compra sigue en la lista con lo que le falta.",
        charges: [
            charge("Súper", day(-20), 1240.5, 1240.5),
            charge("Gasolina", day(-15), 800, 800),
            charge("Laptop", day(-40), 1000, 400),
            restaurant,
        ],
        replenish: [],
        repaid: [],
    },
    {
        label: "Por reponer",
        title: "Lo que se pagó sin guardar",
        text: "Pagas el corte completo, pero a la Laptop le faltaban $600: ese dinero salió de tus apartados y ahora se los debes. También anotas aquí lo que sacas de ellos sin tarjeta.",
        charges: [restaurant],
        replenish: [
            { ...charge("Laptop", day(-40), 1000, 400), card_name: "Tarjeta de ejemplo" },
            { ...charge("Farmacia", day(-3), 300), kind: "purchase" },
        ],
        repaid: [],
    },
    {
        label: "Repones",
        title: "Y lo repones",
        text: "Cuando regresas el dinero, lo marcas y pasa a \"Ya repuesto\". Si fue un error, ahí mismo lo desmarcas.",
        charges: [restaurant],
        replenish: [{ ...charge("Farmacia", day(-3), 300), kind: "purchase" }],
        repaid: [{ ...charge("Laptop", day(-40), 1000, 1000), card_name: "Tarjeta de ejemplo" }],
    },
]

const current = ref(0)
const step = computed(() => steps[current.value])

const sum = (charges: SavingCharge[], key: "amount" | "saved") =>
    charges.reduce((total, c) => total + Number(c[key]), 0)

const toPay = computed(() => sum(step.value.charges, "amount"))
const saved = computed(() => sum(step.value.charges, "saved"))
const owed = computed(
    () => sum(step.value.replenish, "amount") - sum(step.value.replenish, "saved"),
)
</script>

<template>
    <TourSteps v-model="current" :steps="steps">
        <dl class="card is-compact grid grid-cols-3 gap-4">
            <div>
                <dt class="text-note text-muted">Por pagar</dt>
                <dd class="text-large">{{ toCurrency(toPay) }}</dd>
            </div>
            <div>
                <dt class="text-note text-muted">Guardado</dt>
                <dd class="text-large">{{ toCurrency(saved) }}</dd>
            </div>
            <div>
                <dt class="text-note text-warning">Falta</dt>
                <dd class="text-large text-warning">
                    {{ toCurrency(toPay - saved) }}
                </dd>
            </div>
        </dl>

        <section>
            <h3 class="mb-3 section-label text-body">Tarjeta de ejemplo</h3>
            <ul class="card is-list">
                <ChargeRow
                    v-for="c in step.charges"
                    :key="c.concept"
                    :charge="c"
                    readonly
                />
            </ul>
        </section>

        <section v-if="step.replenish.length || step.repaid.length">
            <h3 class="mb-3 section-label text-body">
                Por reponer · {{ toCurrency(owed) }}
            </h3>
            <ul class="card is-list">
                <ChargeRow
                    v-for="c in step.replenish"
                    :key="c.concept"
                    :charge="c"
                    readonly
                />
            </ul>
            <template v-if="step.repaid.length">
                <h3 class="mt-4 mb-3 section-label text-small px-1">Ya repuesto</h3>
                <ul class="card is-list">
                    <ChargeRow
                        v-for="c in step.repaid"
                        :key="c.concept"
                        :charge="c"
                        :repaid-at="today()"
                        readonly
                    />
                </ul>
            </template>
        </section>
    </TourSteps>
</template>
