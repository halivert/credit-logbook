<script setup lang="ts">
import type { Money } from "@/types"
import type { SavingCard } from "@/Components/Savings/types"
import { Head } from "@inertiajs/vue3"
import { computed } from "vue"
import { useFormat } from "@/format"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import ChargeRow from "@/Components/Savings/ChargeRow.vue"

const props = defineProps<{
    /** Each card closes on its own day: what's still to pay on it */
    cards: SavingCard[]
    charged: Money
    saved: Money
    /** The installments among the charges */
    base: Money
    /** saved − charged: negative is missing, positive left over */
    difference: Money
}>()

const { toCurrency, toShortDate } = useFormat()

const difference = computed(() => Number(props.difference))
</script>

<template>
    <Head title="Guardado" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-large sm:text-title text-ink">Guardado</h2>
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
                            <h3 :id="`card-${card.id}`" class="font-medium">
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
                        <ul v-if="card.charges.length" class="card is-list">
                            <ChargeRow
                                v-for="charge in card.charges"
                                :key="`${charge.purchase_id}-${charge.closing_date}`"
                                :charge="charge"
                            />
                        </ul>
                        <p v-else class="card is-empty text-small text-muted">
                            Sin compras por marcar: lo que debes viene de cortes
                            anteriores.
                        </p>
                    </section>
                </template>

                <p v-else class="card is-empty text-center text-small text-muted">
                    No tienes nada por pagar en tus tarjetas.
                </p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
