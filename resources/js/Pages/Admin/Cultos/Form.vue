<template>
  <AdminLayout>

    <!-- HEADER -->
    <div class="mb-8">
      <Link href="/admin/cultos"
            class="text-sm text-gray-500 dark:text-slate-400 hover:text-gray-900 dark:hover:text-white transition">
        ← Voltar
      </Link>
      <h1 class="text-2xl font-bold text-gray-900 dark:text-white mt-4">
        {{ culto ? 'Editar Culto' : 'Novo Culto' }}
      </h1>
    </div>

    <div v-if="$page.props.flash?.success"
         class="mb-4 p-3 rounded-lg bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm font-medium max-w-5xl">
      {{ $page.props.flash.success }}
    </div>

    <div class="grid grid-cols-1 gap-6 max-w-5xl" :class="culto ? 'lg:grid-cols-2' : ''">

    <!-- FORM CARD -->
    <div class="bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-xl shadow-sm p-8 max-w-xl self-start w-full">

      <form @submit.prevent="submit" class="flex flex-col gap-6">

        <!-- NOME -->
        <div>
          <label class="text-xs font-semibold text-gray-500 dark:text-slate-400 uppercase tracking-wider block mb-2">
            Nome
          </label>
          <input v-model="form.nome" type="text"
                 class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                        bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                        focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" />
          <p v-if="form.errors.nome" class="text-red-500 text-xs mt-1">
            {{ form.errors.nome }}
          </p>
        </div>

        <!-- DIA -->
        <div>
          <label class="text-xs font-semibold text-gray-500 dark:text-slate-400 uppercase tracking-wider block mb-2">
            Dia da Semana
          </label>
          <select v-model="form.dia_semana"
                  class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition">
            <option v-for="d in dias" :key="d" :value="d">
              {{ d }}
            </option>
          </select>
        </div>

        <!-- HORÁRIOS -->
        <div>
          <p class="text-xs font-semibold text-gray-500 dark:text-slate-400 uppercase tracking-wider block mb-2">
            Horário do culto
          </p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label for="hora_inicio" class="text-xs text-gray-500 dark:text-slate-400 block mb-1.5">Início</label>
              <input id="hora_inicio" v-model="form.hora_inicio" type="time"
                     class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                            bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                            focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" />
              <p v-if="form.errors.hora_inicio" class="text-red-500 text-xs mt-1">{{ form.errors.hora_inicio }}</p>
            </div>
            <div>
              <label for="hora_fim" class="text-xs text-gray-500 dark:text-slate-400 block mb-1.5">Fim</label>
              <input id="hora_fim" v-model="form.hora_fim" type="time"
                     class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                            bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                            focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" />
              <p v-if="form.errors.hora_fim" class="text-red-500 text-xs mt-1">{{ form.errors.hora_fim }}</p>
            </div>
          </div>
        </div>

        <!-- DESCRIÇÃO -->
        <div>
          <label class="text-xs font-semibold text-gray-500 dark:text-slate-400 uppercase tracking-wider block mb-2">
            Descrição (opcional)
          </label>
          <textarea v-model="form.descricao" rows="3"
                    class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                           bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                           focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition resize-none" />
        </div>

        <!-- ATIVO -->
        <div class="flex items-center gap-3">
          <input v-model="form.ativo" type="checkbox" id="ativo"
                 class="w-4 h-4 text-blue-600 border-gray-300 dark:border-slate-500 rounded focus:ring-blue-500" />
          <label for="ativo" class="text-sm text-gray-600 dark:text-slate-300">
            Exibir no site
          </label>
        </div>

        <!-- BOTÕES -->
        <div class="flex items-center gap-3 pt-4">
          <button type="submit"
                  :disabled="form.processing"
                  class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold shadow-sm transition disabled:opacity-50">
            {{ form.processing ? 'Salvando...' : (culto ? 'Salvar Alterações' : 'Criar Culto') }}
          </button>
          <Link href="/admin/cultos"
                class="text-sm text-gray-500 dark:text-slate-400 hover:text-gray-900 dark:hover:text-white transition">
            Cancelar
          </Link>
        </div>

      </form>
    </div>

    <!-- EXCEÇÕES -->
    <div v-if="culto" class="bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-xl shadow-sm p-8 self-start">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white">Exceções</h2>
      <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">
        Dias em que este culto não acontece ou muda de dia e horário. Valem no site, no planejador de escalas, no calendário, nos lembretes do app e na agenda da semana.
      </p>

      <!-- Lista -->
      <ul v-if="excecoes.length" class="mt-5 divide-y divide-gray-100 dark:divide-slate-700/50 border border-gray-200 dark:border-slate-700 rounded-lg">
        <li v-for="e in excecoes" :key="e.id" class="flex items-start justify-between gap-3 px-4 py-3">
          <div>
            <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ dataLonga(e.data) }}</p>
            <p class="text-xs mt-0.5" :class="e.cancelado ? 'text-red-600 dark:text-red-400' : 'text-amber-700 dark:text-amber-400'">
              {{ resumoExcecao(e) }}
            </p>
            <p v-if="e.observacao" class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">{{ e.observacao }}</p>
          </div>
          <button type="button" @click="removerExcecao(e)"
                  class="text-xs font-semibold text-gray-500 dark:text-slate-400 hover:text-red-600 px-2 py-1 rounded hover:bg-red-50 dark:hover:bg-red-900/20 transition flex-shrink-0">
            Remover
          </button>
        </li>
      </ul>
      <p v-else class="mt-5 text-sm text-gray-400 dark:text-slate-500">Nenhuma exceção marcada.</p>

      <!-- Nova exceção -->
      <form @submit.prevent="salvarExcecao" class="mt-6 pt-6 border-t border-gray-100 dark:border-slate-700/50 flex flex-col gap-4">
        <div>
          <label for="excecao_data" class="text-xs font-semibold text-gray-500 dark:text-slate-400 uppercase tracking-wider block mb-2">Dia</label>
          <select id="excecao_data" v-model="excecao.dia"
                  class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition">
            <option value="" disabled>Escolha o dia</option>
            <option v-for="d in proximas_datas" :key="d" :value="d">{{ dataLonga(d) }}</option>
          </select>
          <p v-if="excecao.errors.data" class="text-red-500 text-xs mt-1">{{ excecao.errors.data }}</p>
        </div>

        <div class="flex flex-col sm:flex-row gap-2">
          <label class="flex-1 flex items-center gap-2 border rounded-lg px-4 py-3 text-sm cursor-pointer transition"
                 :class="excecao.cancelado
                   ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/20 text-gray-900 dark:text-white'
                   : 'border-gray-300 dark:border-slate-600 text-gray-600 dark:text-slate-300'">
            <input type="radio" v-model="excecao.cancelado" :value="true" class="text-blue-600" />
            Não vai ter culto
          </label>
          <label class="flex-1 flex items-center gap-2 border rounded-lg px-4 py-3 text-sm cursor-pointer transition"
                 :class="!excecao.cancelado
                   ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/20 text-gray-900 dark:text-white'
                   : 'border-gray-300 dark:border-slate-600 text-gray-600 dark:text-slate-300'">
            <input type="radio" v-model="excecao.cancelado" :value="false" class="text-blue-600" />
            Muda de dia ou horário
          </label>
        </div>

        <div v-if="!excecao.cancelado" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label for="excecao_nova_data" class="text-xs text-gray-500 dark:text-slate-400 block mb-1.5">Nova data</label>
            <input id="excecao_nova_data" v-model="excecao.nova_data" type="date"
                   class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                          bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                          focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" />
            <p v-if="excecao.errors.nova_data" class="text-red-500 text-xs mt-1">{{ excecao.errors.nova_data }}</p>
          </div>
          <div>
            <label for="excecao_novo_horario" class="text-xs text-gray-500 dark:text-slate-400 block mb-1.5">Novo horário</label>
            <input id="excecao_novo_horario" v-model="excecao.novo_horario" type="time"
                   class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                          bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                          focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" />
            <p v-if="excecao.errors.novo_horario" class="text-red-500 text-xs mt-1">{{ excecao.errors.novo_horario }}</p>
          </div>
        </div>

        <div>
          <label for="excecao_observacao" class="text-xs text-gray-500 dark:text-slate-400 block mb-1.5">Aviso que aparece no site (opcional)</label>
          <input id="excecao_observacao" v-model="excecao.observacao" type="text" maxlength="255"
                 placeholder="Ex: Neste dia teremos a vigília no lugar do culto."
                 class="w-full border border-gray-300 dark:border-slate-600 rounded-lg px-4 py-3 text-sm
                        bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                        focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" />
          <p v-if="excecao.errors.observacao" class="text-red-500 text-xs mt-1">{{ excecao.errors.observacao }}</p>
        </div>

        <div>
          <button type="submit" :disabled="excecao.processing || !excecao.dia"
                  class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold shadow-sm transition disabled:opacity-50">
            {{ excecao.processing ? 'Salvando...' : 'Marcar exceção' }}
          </button>
        </div>
      </form>
    </div>

    </div>

  </AdminLayout>
</template>

<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'

const props = defineProps({
  culto: Object,
  excecoes: { type: Array, default: () => [] },
  proximas_datas: { type: Array, default: () => [] },
})

const dias = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']

const form = useForm({
  nome:       props.culto?.nome       ?? '',
  dia_semana: props.culto?.dia_semana ?? 'Domingo',
  horario:    props.culto?.horario    ?? '',
  hora_inicio: props.culto?.hora_inicio ?? horarioParaTime(props.culto?.horario),
  hora_fim:    props.culto?.hora_fim    ?? '',
  descricao:  props.culto?.descricao  ?? '',
  ativo:      props.culto?.ativo      ?? false,
})

function submit() {
  form.transform((data) => ({
    ...data,
    // Mantém o campo legado usado nas áreas públicas com o horário de início.
    horario: data.hora_inicio,
  }))

  if (props.culto) {
    form.put(`/admin/cultos/${props.culto.id}`)
  } else {
    form.post('/admin/cultos')
  }
}

// Exceções: dias em que o culto não acontece ou muda de dia e horário
// O campo se chama "dia" porque "data" é um método do useForm do Inertia: usar esse
// nome quebra o envio. Ele vira "data" só na hora de mandar.
const excecao = useForm({ dia: '', cancelado: true, nova_data: '', novo_horario: '', observacao: '' })

function salvarExcecao() {
  excecao.transform(({ dia, ...resto }) => ({ ...resto, data: dia })).post(`/admin/cultos/${props.culto.id}/excecoes`, {
    preserveScroll: true,
    onSuccess: () => excecao.reset(),
  })
}

function removerExcecao(e) {
  if (!confirm(`Remover a exceção de ${dataCurta(e.data)}?`)) return
  router.delete(`/admin/cultos/${props.culto.id}/excecoes/${e.id}`, { preserveScroll: true })
}

function dataLonga(d) {
  const texto = new Date(d + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' })
  return texto.charAt(0).toUpperCase() + texto.slice(1)
}

function dataCurta(d) {
  return new Date(d + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit' })
}

function resumoExcecao(e) {
  if (e.cancelado) return 'Não vai ter culto'
  const partes = []
  if (e.nova_data) partes.push(`passa para ${dataCurta(e.nova_data)}`)
  if (e.novo_horario) partes.push(`às ${e.novo_horario}`)
  return partes.length ? `Muda: ${partes.join(', ')}` : 'Sem mudança'
}

function horarioParaTime(horario) {
  const partes = String(horario || '').trim().match(/^(\d{1,2})[:h](\d{2})$/i)
  if (!partes) return ''
  return `${partes[1].padStart(2, '0')}:${partes[2]}`
}
</script>
