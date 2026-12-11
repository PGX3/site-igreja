<template>
  <Head>
    <title>Página não encontrada</title>
  </Head>
  <MainLayout>
    <section class="relative min-h-[70vh] px-6 sm:px-10 md:px-20 pt-40 pb-24 overflow-hidden flex items-center">
      <div class="absolute inset-0 pointer-events-none"
           style="background: radial-gradient(ellipse at 70% 30%, rgba(0,167,255,0.07) 0%, transparent 55%)"></div>

      <div class="relative z-10 w-full max-w-5xl">
        <p class="section-label">Erro 404</p>
        <h1 class="section-title text-[clamp(38px,6vw,80px)] text-white leading-[0.95]">
          Página não encontrada<span class="text-[var(--blue)]">.</span>
        </h1>
        <p class="mt-6 text-white/50 text-[15px] leading-[1.8] max-w-xl">
          O endereço que você abriu não existe mais ou mudou de lugar. As mensagens continuam todas aqui.
        </p>

        <div class="mt-10 flex flex-col sm:flex-row gap-4">
          <Link href="/pregacoes" class="btn-primary text-center">→ Ver Pregações</Link>
          <Link href="/" class="btn-ghost text-center">→ Página Inicial</Link>
        </div>
      </div>
    </section>
  </MainLayout>
</template>

<script setup>
import MainLayout from '@/Layouts/MainLayout.vue'
import { Head, Link } from '@inertiajs/vue3'

defineProps({
  meta: Object,
})
</script>
