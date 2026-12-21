<script setup lang="ts">
import type { Money } from "@/types"
import type {
    PersonOwed,
    Replenished,
    Replenishment,
    SavingCard,
    SavingCharge,
} from "@/Components/Savings/types"
import { Head, router } from "@inertiajs/vue3"
import { computed } from "vue"
import { useFormat } from "@/format"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import ChargeRow from "@/Components/Savings/ChargeRow.vue"
import AddReplenishment from "@/Components/Savings/AddReplenishment.vue"
import TrashIcon from "@/Components/Icons/TrashIcon.vue"
import ReadOnlyNotice from "@/Components/CreditCards/ReadOnlyNotice.vue"
import TourDialog from "@/Components/Tour/TourDialog.vue"
import SavingsTour from "@/Components/Savings/SavingsTour.vue"

const props = defineProps<{
    /** Each card closes on its own day: what's still to pay on it */
    cards: SavingCard[]
    charged: Money
    saved: Money
    /** The installments among the charges */
    base: Money
    /** saved − charged: negative is missing, positive left over */
    difference: Money
    cardLimit: number | null
    /** What the cards are missing plus what the pockets are */
    missing: Money
    /** Owed to the savings pockets */
    replenish: {
        /** Past closings' charges that weren't saved in full */
        charges: SavingCharge[]
        /** Taken from the pockets without a card */
        manual: Replenishment[]
        /** Put back in full, latest first */
        history: Replenished[]
        total: Money
    }
    /** What others owe of the purchases they pay part of, not saved yet */
    owedByPeople: PersonOwed[]
}>()

const { toCurrency, toShortDate } = useFormat()

const difference = computed(() => Number(props.difference))

// What's taken by hand is marked like a charge: put back all of it or part
function asCharge(item: Replenishment): SavingCharge {
    return {
        purchase_id: item.id,
        closing_date: item.date,
        date: item.date,
        concept: item.concept,
        kind: "purchase",
        amount: item.amount,
        saved: item.repaid,
    }
}

function isManual(item: Replenished): item is Replenishment & {
    repaid_at: string
} {
    return "id" in item
}

function destroy(item: Replenishment) {
    if (!confirm(`¿Borrar "${item.concept}"?`)) {
        return
    }

    router.delete(route("replenishments.destroy", item.id), {
        preserveScroll: true,
    })
}
</script>

<template>
    <Head title="Guardado" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-large sm:text-title text-ink">Guardado</h2>
                <!-- Empty, it's offered below as the way to start -->
                <TourDialog v-if="cards.length" title="Así funciona Guardado">
                    <SavingsTour />
                </TourDialog>
            </div>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-3xl mx-auto px-4 sm:px-6 space-y-8">
                <p class="reading text-small text-muted">
                    Marca lo que ya pasaste a tus apartados para pagar las
                    tarjetas. Si solo guardaste una parte, usa "Parcial".
                </p>

                <template v-if="cards.length">
                    <dl class="card is-compact grid grid-cols-2 gap-4">
                        <div>
                            <dt class="text-note text-muted">Por pagar</dt>
                            <dd class="text-large">{{ toCurrency(charged) }}</dd>
                        </div>
                        <div>
                            <dt class="text-note text-muted">Guardado</dt>
                            <dd class="text-large">{{ toCurrency(saved) }}</dd>
                        </div>
                        <div>
                            <dt
                                class="text-note"
                                :class="difference < 0 ? 'text-warning' : 'text-success'"
                            >
                                {{ difference < 0 ? "Falta" : "Sobra" }}
                            </dt>
                            <dd
                                class="text-title leading-none"
                                :class="difference < 0 ? 'text-warning' : 'text-success'"
                            >
                                {{ toCurrency(Math.abs(difference)) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-note text-muted">Base (mensualidades)</dt>
                            <dd class="text-large">{{ toCurrency(base) }}</dd>
                        </div>
                    </dl>

                    <section
                        v-for="card in cards"
                        :key="card.id"
                        class="space-y-2"
                        :aria-labelledby="`card-${card.id}`"
                    >
                        <header class="px-1">
                            <h3 :id="`card-${card.id}`" class="font-medium truncate">
                                {{ card.name }}
                            </h3>
                            <p v-if="card.owed" class="text-note text-muted">
                                Corte {{ toShortDate(card.owed.closing_date) }} ·
                                pagar {{ toCurrency(card.owed.to_avoid_interest) }}
                                antes del {{ toShortDate(card.owed.due_date) }}
                            </p>
                            <p class="text-note text-muted">
                                Siguiente corte
                                {{ toShortDate(card.next_closing_date) }}
                            </p>
                        </header>
                        <ReadOnlyNotice
                            v-if="card.read_only"
                            :card-limit="cardLimit"
                        />
                        <ul v-if="card.charges.length" class="card is-list">
                            <ChargeRow
                                v-for="charge in card.charges"
                                :key="`${charge.purchase_id}-${charge.closing_date}`"
                                :charge="{ ...charge, read_only: card.read_only }"
                            />
                        </ul>
                        <p v-else class="card is-empty text-small text-muted">
                            Sin compras por marcar: lo que debes viene de cortes
                            anteriores.
                        </p>
                    </section>
                </template>

                <div v-else class="card is-empty text-center space-y-3">
                    <p class="text-small text-muted">
                        No tienes nada por pagar en tus tarjetas. Cuando anotes
                        compras, aquí marcas lo que vas apartando para pagarlas.
                    </p>
                    <TourDialog title="Así funciona Guardado" prominent>
                        <SavingsTour />
                    </TourDialog>
                </div>

                <!-- What others owe of their part of the purchases -->
                <section
                    v-if="owedByPeople.length"
                    class="space-y-4"
                    aria-labelledby="owed-title"
                >
                    <header class="px-1">
                        <h3 id="owed-title" class="section-label text-body">
                            Lo que te deben
                        </h3>
                        <p class="text-note text-muted">
                            Su parte de lo que falta guardar o reponer. Al
                            marcarlo como guardado deja de contar.
                        </p>
                    </header>

                    <ul class="card is-list">
                        <li v-for="person in owedByPeople" :key="person.name" class="py-3">
                            <details>
                                <summary
                                    class="flex items-center justify-between gap-3 cursor-pointer"
                                >
                                    <span class="truncate">{{ person.name }}</span>
                                    <span class="text-large shrink-0">
                                        {{ toCurrency(person.amount) }}
                                    </span>
                                </summary>
                                <ul class="mt-2 space-y-1">
                                    <li
                                        v-for="charge in person.charges"
                                        :key="`${charge.purchase_id}-${charge.closing_date}`"
                                        class="flex justify-between gap-3 text-small"
                                    >
                                        <span class="truncate">
                                            {{ charge.concept }}
                                            <span class="text-muted">
                                                · {{ charge.card_name }} · corte
                                                {{ toShortDate(charge.closing_date) }}
                                            </span>
                                        </span>
                                        <span class="shrink-0">
                                            {{ toCurrency(charge.amount) }}
                                        </span>
                                    </li>
                                </ul>
                            </details>
                        </li>
                    </ul>
                </section>

                <!-- Owed to the savings pockets -->
                <section class="space-y-4" aria-labelledby="replenish-title">
                    <header class="px-1">
                        <h3 id="replenish-title" class="section-label text-body">
                            Por reponer
                        </h3>
                        <p class="text-note text-muted">
                            Lo que se pagó sin tenerlo guardado o que sacaste de
                            tus apartados. Márcalo conforme lo repongas.
                        </p>
                    </header>

                    <dl class="card is-compact grid grid-cols-2 gap-4">
                        <div>
                            <dt class="text-note text-muted">Por reponer</dt>
                            <dd class="text-large">
                                {{ toCurrency(replenish.total) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-note text-muted">
                                Falta en total
                            </dt>
                            <dd class="text-large">
                                {{ toCurrency(missing) }}
                            </dd>
                        </div>
                    </dl>

                    <ul
                        v-if="replenish.charges.length || replenish.manual.length"
                        class="card is-list"
                    >
                        <ChargeRow
                            v-for="charge in replenish.charges"
                            :key="`${charge.purchase_id}-${charge.closing_date}`"
                            :charge="charge"
                        />
                        <ChargeRow
                            v-for="item in replenish.manual"
                            :key="item.id"
                            :charge="asCharge(item)"
                            :url="route('replenishments.update', item.id)"
                        >
                            <template #actions>
                                <button
                                    type="button"
                                    class="btn is-error is-icon shrink-0"
                                    @click="destroy(item)"
                                >
                                    <TrashIcon class="size-4" />
                                    <span class="sr-only">
                                        Borrar {{ item.concept }}
                                    </span>
                                </button>
                            </template>
                        </ChargeRow>
                    </ul>
                    <p v-else class="card is-empty text-center text-small text-muted">
                        Nada por reponer.
                    </p>

                    <details v-if="replenish.history.length" class="space-y-2">
                        <summary class="section-label text-small px-1">
                            Ya repuesto ({{ replenish.history.length }})
                        </summary>
                        <p class="text-note text-muted px-1">
                            Si marcaste algo por error, desmárcalo y regresa a
                            por reponer.
                        </p>
                        <ul class="card is-list">
                            <template
                                v-for="item in replenish.history"
                                :key="isManual(item) ? item.id : `${item.purchase_id}-${item.closing_date}`"
                            >
                                <ChargeRow
                                    v-if="isManual(item)"
                                    :charge="asCharge(item)"
                                    :url="route('replenishments.update', item.id)"
                                    :repaid-at="item.repaid_at"
                                />
                                <ChargeRow
                                    v-else
                                    :charge="item"
                                    :repaid-at="item.repaid_at"
                                />
                            </template>
                        </ul>
                    </details>

                    <AddReplenishment />
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
