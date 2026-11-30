<script setup lang="ts">
import type { Money } from "@/types"
import type { SavingCard } from "@/Components/Savings/types"
import { Head } from "@inertiajs/vue3"
import { computed } from "vue"
import { useFormat } from "@/format"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import ChargeRow from "@/Components/Savings/ChargeRow.vue"

const props = defineProps<{
    /** The latest closing of the cards that still owe it */
    current: {
        cards: SavingCard[]
        /** Sum of the payments to avoid interest */
        to_pay: Money
        saved: Money
        /** The installments of the closing */
        base: Money
        /** saved − to_pay: negative is missing, positive left over */
        difference: Money
    }
    /** Charged since the closing, for the next statement */
    next: {
        cards: SavingCard[]
        charged: Money
        saved: Money
        base: Money
    }
}>()

const { toCurrency, toShortDate } = useFormat()

const difference = computed(() => Number(props.current.difference))
const nextMissing = computed(
    () => Number(props.next.charged) - Number(props.next.saved),
)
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

                <!-- The latest closing -->
                <section class="space-y-4" aria-labelledby="current-title">
                    <h3 id="current-title" class="section-label text-body">
                        Este corte
                    </h3>

                    <template v-if="current.cards.length">
                        <dl class="card is-compact grid grid-cols-2 gap-4">
                            <div>
                                <dt class="text-note text-muted">A pagar</dt>
                                <dd class="text-large">
                                    {{ toCurrency(current.to_pay) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-note text-muted">Guardado</dt>
                                <dd class="text-large">
                                    {{ toCurrency(current.saved) }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-note"
                                    :class="
                                        difference < 0
                                            ? 'text-warning'
                                            : 'text-success'
                                    "
                                >
                                    {{ difference < 0 ? "Falta" : "Sobra" }}
                                </dt>
                                <dd
                                    class="text-title leading-none"
                                    :class="
                                        difference < 0
                                            ? 'text-warning'
                                            : 'text-success'
                                    "
                                >
                                    {{ toCurrency(Math.abs(difference)) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-note text-muted">
                                    Base (mensualidades)
                                </dt>
                                <dd class="text-large">
                                    {{ toCurrency(current.base) }}
                                </dd>
                            </div>
                        </dl>

                        <section
                            v-for="card in current.cards"
                            :key="card.id"
                            class="space-y-2"
                        >
                            <header class="px-1">
                                <h4 class="font-medium">{{ card.name }}</h4>
                                <p class="text-note text-muted">
                                    Corte {{ toShortDate(card.closing_date) }} ·
                                    pagar
                                    {{ toCurrency(card.to_avoid_interest ?? 0) }}
                                    antes del
                                    {{ toShortDate(card.due_date ?? "") }}
                                </p>
                            </header>
                            <ul v-if="card.charges.length" class="card is-list">
                                <ChargeRow
                                    v-for="charge in card.charges"
                                    :key="`${charge.purchase_id}-${charge.closing_date}`"
                                    :charge="charge"
                                />
                            </ul>
                            <p
                                v-else
                                class="card is-empty text-small text-muted"
                            >
                                Sin compras en este corte: lo que debes viene
                                de cortes anteriores.
                            </p>
                        </section>
                    </template>

                    <p
                        v-else
                        class="card is-empty text-center text-small text-muted"
                    >
                        No debes nada del último corte de tus tarjetas.
                    </p>
                </section>

                <!-- Since the closing -->
                <section
                    v-if="next.cards.length"
                    class="space-y-4"
                    aria-labelledby="next-title"
                >
                    <h3 id="next-title" class="section-label text-body">
                        Siguiente corte
                    </h3>

                    <dl class="card is-compact grid grid-cols-2 gap-4">
                        <div>
                            <dt class="text-note text-muted">Cargado</dt>
                            <dd class="text-large">
                                {{ toCurrency(next.charged) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-note text-muted">Guardado</dt>
                            <dd class="text-large">
                                {{ toCurrency(next.saved) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-note text-muted">
                                Falta por guardar
                            </dt>
                            <dd class="text-large">
                                {{ toCurrency(Math.max(0, nextMissing)) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-note text-muted">
                                Base (mensualidades)
                            </dt>
                            <dd class="text-large">
                                {{ toCurrency(next.base) }}
                            </dd>
                        </div>
                    </dl>

                    <section
                        v-for="card in next.cards"
                        :key="card.id"
                        class="space-y-2"
                    >
                        <header class="px-1">
                            <h4 class="font-medium">{{ card.name }}</h4>
                            <p class="text-note text-muted">
                                Corte {{ toShortDate(card.closing_date) }}
                            </p>
                        </header>
                        <ul class="card is-list">
                            <ChargeRow
                                v-for="charge in card.charges"
                                :key="`${charge.purchase_id}-${charge.closing_date}`"
                                :charge="charge"
                            />
                        </ul>
                    </section>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
