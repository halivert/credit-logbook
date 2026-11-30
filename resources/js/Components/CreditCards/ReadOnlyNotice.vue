<script setup lang="ts">
import { Link } from "@inertiajs/vue3"

defineProps<{
    cardLimit: number | null
}>()
</script>

<template>
    <p class="reading notice is-warning text-small">
        Esta tarjeta es de solo lectura: tu plan incluye {{ cardLimit }}
        tarjetas y estas son las más recientes. Puedes verla y borrarla; si
        borras otra, vuelve a poder editarse.
        <Link
            v-if="$page.props.features.pricing"
            :href="route('pricing')"
            class="link"
            >Ver planes</Link
        >
    </p>
</template>
