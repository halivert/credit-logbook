<script setup lang="ts">
defineProps<{
    cardLimit: number | null
}>()
</script>

<template>
    <p class="reading notice is-warning text-small">
        Esta tarjeta es de solo lectura: tu plan incluye {{ cardLimit }}
        tarjetas y estas son las más recientes. Puedes verla y borrarla; si
        borras otra, vuelve a poder editarse.
    </p>
</template>
