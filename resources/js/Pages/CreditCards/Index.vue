<script setup lang="ts">
import type { CreditCard, LengthAwarePaginator } from "@/types"
import { Head, Link } from "@inertiajs/vue3"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import CreditCardSummary from "@/Components/CreditCards/CreditCardSummary.vue"
import Pagination from "@/Components/Pagination.vue"
import LockIcon from "@/Components/Icons/LockIcon.vue"
import TourDialog from "@/Components/Tour/TourDialog.vue"
import LogbookTour from "@/Components/Welcome/LogbookTour.vue"

defineProps<{
    creditCards: LengthAwarePaginator<CreditCard>
    /** null when the plan has no limit */
    cardLimit: number | null
    canAddCreditCard: boolean
}>()
</script>

<template>
    <Head title="Tarjetas de crédito" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-large sm:text-title text-ink">Tarjetas</h2>
                <TourDialog title="Así funciona Tarjetero">
                    <LogbookTour />
                </TourDialog>
            </div>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 space-y-6">
                <ul
                    v-if="creditCards.data.length"
                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <li v-for="creditCard in creditCards.data" :key="creditCard.id">
                        <Link
                            :href="route('credit-cards.show', creditCard)"
                            class="card is-compact is-link block h-full"
                        >
                            <!-- Over the plan's limit: said before anything else -->
                            <p
                                v-if="creditCard.read_only"
                                class="notice is-warning mb-3 flex items-center gap-2 py-1"
                            >
                                <LockIcon class="size-4 shrink-0" />
                                Solo lectura
                            </p>
                            <CreditCardSummary :credit-card="creditCard" />
                        </Link>
                    </li>
                </ul>

                <div
                    v-else
                    class="card is-empty text-center"
                >
                    <p class="text-large">Aún no tienes tarjetas</p>
                    <p class="mt-1 text-small text-muted">
                        Agrega una para llevar sus compras, pagos y fechas.
                    </p>
                </div>

                <Pagination
                    v-if="creditCards.last_page > 1"
                    :links="creditCards.links"
                />

                <Link
                    v-if="canAddCreditCard"
                    class="btn is-primary flex sm:inline-flex justify-center"
                    :href="route('credit-cards.create')"
                >
                    Agregar tarjeta
                </Link>
                <p v-else class="reading notice is-warning text-small">
                    Tu plan incluye {{ cardLimit }} tarjetas. Para agregar otra,
                    borra una de las que tienes<template
                        v-if="$page.props.features.pricing"
                        >, o
                        <Link :href="route('pricing')" class="link"
                            >mira los planes</Link
                        ></template
                    >.
                </p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
