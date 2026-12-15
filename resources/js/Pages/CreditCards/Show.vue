<script setup lang="ts">
import type { CreditCard, Purchase, SimplePaginator } from "@/types"
import { Head, Link, router } from "@inertiajs/vue3"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import CreditCardSummary from "@/Components/CreditCards/CreditCardSummary.vue"
import PurchaseRow from "@/Components/CreditCards/PurchaseRow.vue"
import PencilIcon from "@/Components/Icons/PencilIcon.vue"
import DeleteCreditCard from "@/Components/CreditCards/DeleteCreditCard.vue"
import ReadOnlyNotice from "@/Components/CreditCards/ReadOnlyNotice.vue"

defineProps<{
    creditCard: CreditCard
    readOnly: boolean
    cardLimit: number | null
    purchases: SimplePaginator<Purchase>
    installmentPurchases: Purchase[]
}>()

function deletePurchase(purchase: Purchase) {
    if (confirm(`¿Borrar "${purchase.concept}"?`)) {
        router.delete(route("purchases.destroy", purchase), {
            preserveScroll: true,
        })
    }
}
</script>

<template>
    <Head :title="creditCard.name" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2
                    class="text-large sm:text-title text-ink truncate"
                >
                    {{ creditCard.name }}
                </h2>

                <Link
                    v-if="!readOnly"
                    :href="route('credit-cards.edit', creditCard)"
                    class="btn is-icon shrink-0"
                >
                    <PencilIcon class="size-4" />
                    <span class="sr-only">Editar tarjeta</span>
                </Link>
            </div>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-3xl mx-auto px-4 sm:px-6 space-y-6">
                <ReadOnlyNotice v-if="readOnly" :card-limit="cardLimit" />

                <section
                    class="card is-compact"
                >
                    <CreditCardSummary
                        :credit-card="creditCard"
                        :show-name="false"
                    />
                </section>

                <div v-if="!readOnly" class="grid grid-cols-2 gap-4 px-1">
                    <Link
                        :href="route('credit-cards.purchases.create', creditCard)"
                        class="btn is-primary flex justify-center items-center"
                    >
                        Agregar compra
                    </Link>
                    <Link
                        :href="route('credit-cards.payments.create', creditCard)"
                        class="btn flex justify-center items-center"
                    >
                        Registrar pago
                    </Link>
                </div>

                <!-- Nothing to do there on a read-only card -->
                <div
                    v-if="!readOnly"
                    class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-center"
                >
                    <Link
                        :href="route('credit-cards.reconciliation.show', creditCard)"
                        class="link"
                    >
                        Conciliar con tu estado de cuenta
                    </Link>
                    <Link
                        :href="route('credit-cards.statement-import.create', creditCard)"
                        class="link"
                    >
                        Importar estado de cuenta
                    </Link>
                </div>

                <section v-if="installmentPurchases.length">
                    <h3
                        class="mb-3 section-label text-body"
                    >
                        A meses
                    </h3>
                    <ul
                        class="card is-list"
                    >
                        <PurchaseRow
                            v-for="purchase in installmentPurchases"
                            :key="purchase.id"
                            :purchase="purchase"
                            :readonly="readOnly"
                            @delete="deletePurchase"
                        />
                    </ul>
                </section>

                <section>
                    <h3
                        class="mb-3 section-label text-body"
                    >
                        Compras
                    </h3>
                    <ul
                        v-if="purchases.data.length"
                        class="card is-list"
                    >
                        <PurchaseRow
                            v-for="purchase in purchases.data"
                            :key="purchase.id"
                            :purchase="purchase"
                            :readonly="readOnly"
                            @delete="deletePurchase"
                        />
                    </ul>
                    <p
                        v-else
                        class="card is-empty text-center text-small text-muted"
                    >
                        Aún no hay compras en esta tarjeta.
                    </p>

                    <nav
                        v-if="purchases.prev_page_url || purchases.next_page_url"
                        class="mt-3 flex justify-between text-small"
                    >
                        <Link
                            v-if="purchases.prev_page_url"
                            :href="purchases.prev_page_url"
                            preserve-scroll
                            class="link"
                        >
                            ← Más recientes
                        </Link>
                        <span v-else />
                        <Link
                            v-if="purchases.next_page_url"
                            :href="purchases.next_page_url"
                            preserve-scroll
                            class="link"
                        >
                            Más antiguas →
                        </Link>
                    </nav>
                </section>

                <!-- Editing is closed, so deleting lives here -->
                <DeleteCreditCard v-if="readOnly" :credit-card="creditCard" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
