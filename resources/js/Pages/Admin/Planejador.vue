<template>
  <AdminLayout>

    <!-- HEADER -->
    <div class="mb-6 flex flex-col lg:flex-row lg:items-end justify-between gap-4">
      <div>
        <p class="text-xs tracking-widest uppercase text-gray-400 dark:text-slate-500 mb-1">Gestão</p>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white">Planejador de Escalas</h1>
        <p class="text-gray-500 dark:text-slate-400 text-sm mt-1">Monte o mês inteiro numa grade. Cada célula preenchida vira uma escala.</p>
        <span v-if="agregado" class="inline-block mt-2 text-xs font-semibold text-violet-700 dark:text-violet-300 bg-violet-50 dark:bg-violet-900/30 px-2.5 py-1 rounded-full">👁 Visão de todos os subgrupos. Para escalar, escolha um subgrupo</span>
        <span v-else-if="!editavel" class="inline-block mt-2 text-xs font-semibold text-gray-500 dark:text-slate-400 bg-gray-100 dark:bg-slate-700 px-2.5 py-1 rounded-full">👁 Somente leitura, você não lidera este grupo</span>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <select :value="grupo_id" @change="trocar({ grupo_id: $event.target.value })"
                class="rounded-lg border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-700 text-gray-900 dark:text-white text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
          <option v-for="g in grupos" :key="g.id" :value="g.id">{{ g.nome }}{{ g.agregador ? ' (todos os subgrupos)' : '' }}</option>
        </select>
        <div class="flex items-center gap-1">
          <button @click="trocar({ mes: prev })" class="w-9 h-9 rounded-lg border border-gray-200 dark:border-slate-600 text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 text-lg">‹</button>
          <span class="px-2 text-sm font-semibold text-gray-700 dark:text-slate-200 min-w-[120px] text-center">{{ label }}</span>
          <button @click="trocar({ mes: next })" class="w-9 h-9 rounded-lg border border-gray-200 dark:border-slate-600 text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 text-lg">›</button>
        </div>
      </div>
    </div>

    <!-- FLASH -->
    <div v-if="$page.props.flash?.success"
         class="mb-4 p-3 rounded-lg bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm font-medium">
      {{ $page.props.flash.success }}
    </div>

    <div v-if="!funcoes.length"
         class="p-6 rounded-xl bg-amber-50 dark:bg-amber-900/40 border border-amber-300 dark:border-amber-700 text-sm text-amber-800 dark:text-amber-100">
      Este grupo não tem funções cadastradas. Adicione funções em
      <Link :href="`/admin/grupos/${grupo_id}/edit`" class="underline font-bold text-amber-900 dark:text-white">Editar grupo</Link>
      (ex: Transmissão, Câmera, Telão) para montar as colunas.
    </div>

    <template v-else>
      <!-- GRADE (desktop) -->
      <div class="hidden lg:block bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-xl shadow-sm overflow-x-auto">
        <table class="w-full text-sm border-collapse min-w-[720px]">
          <thead>
            <tr class="bg-gray-50 dark:bg-slate-900/40 text-left">
              <th class="px-3 py-2.5 font-semibold text-gray-600 dark:text-slate-300 sticky left-0 bg-gray-50 dark:bg-slate-900/40 z-10 whitespace-nowrap">Dia</th>
              <th v-for="f in funcoes" :key="f" class="px-3 py-2.5 font-semibold text-gray-600 dark:text-slate-300 whitespace-nowrap">{{ f }}</th>
              <th class="px-3 py-2.5 font-semibold text-gray-600 dark:text-slate-300 whitespace-nowrap">Não pode</th>
              <th class="px-2 py-2.5"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, ri) in linhas" :key="ri"
                class="border-t border-gray-100 dark:border-slate-700/50" :class="corLinha(row).fundo">
              <!-- Dia -->
              <td class="px-3 py-2 sticky left-0 z-10 whitespace-nowrap border-l-4" :class="[corLinha(row).fundo || 'bg-white dark:bg-slate-800', corLinha(row).barra]">
                <span class="font-semibold text-gray-900 dark:text-white">{{ row.dia }}</span>
                <span class="text-xs text-gray-400 dark:text-slate-500 ml-1 capitalize">{{ row.semana }}</span>
                <span v-if="row.vinculo" class="block text-[10px] text-gray-400 dark:text-slate-500 truncate max-w-[130px]">{{ row.vinculo }}</span>
                <span v-if="row.grupo" class="block text-[10px] font-semibold text-violet-600 dark:text-violet-300 truncate max-w-[130px]">{{ row.grupo }}</span>
                <span v-if="row.aviso" class="block text-[10px] font-semibold text-red-600 dark:text-red-400 max-w-[130px] whitespace-normal">⚠ {{ row.aviso }}</span>
              </td>
              <!-- Funções -->
              <td v-for="f in funcoes" :key="f" class="px-1.5 py-1.5">
                <select :value="row.cells[f] ?? ''" @change="setCell(row, f, $event.target.value)"
                        :disabled="!editavel"
                        class="w-full min-w-[120px] rounded-md text-xs font-semibold px-2 py-1.5 border transition focus:outline-none focus:ring-2 focus:ring-blue-500"
                        :class="[
                          editavel ? 'cursor-pointer' : 'cursor-default',
                          row.sugeridas[f] ? 'ring-2 ring-violet-400 dark:ring-violet-500' : '',
                          row.cells[f]
                            ? 'border-transparent'
                            : 'border-dashed border-gray-300 dark:border-slate-500 text-gray-400 dark:text-slate-400 bg-gray-50 dark:bg-slate-700/40' + (editavel ? ' hover:border-blue-400 hover:text-blue-500' : ''),
                        ]"
                        :style="cellStyle(row.cells[f])">
                  <option value="">+ Escalar</option>
                  <template v-if="opcoes[f].outros.length && opcoes[f].aptos.length">
                    <optgroup label="Fazem esta função">
                      <option v-for="m in opcoes[f].aptos" :key="m.id" :value="m.id">{{ rotuloOpcao(row, f, m) }}</option>
                    </optgroup>
                    <optgroup label="Outros do grupo">
                      <option v-for="m in opcoes[f].outros" :key="m.id" :value="m.id">{{ rotuloOpcao(row, f, m) }}</option>
                    </optgroup>
                  </template>
                  <template v-else>
                    <option v-for="m in opcoes[f].todos" :key="m.id" :value="m.id">{{ rotuloOpcao(row, f, m) }}</option>
                  </template>
                </select>
                <p v-if="row.cells[f] && outrasFuncoes(row, f, row.cells[f]).length" class="text-[10px] text-amber-600 dark:text-amber-400 mt-0.5 px-1">
                  ⚠ também em {{ outrasFuncoes(row, f, row.cells[f]).join(', ') }}
                </p>
                <p v-if="row.cells[f] && conflito(row, row.cells[f])" class="text-[10px] text-red-500 mt-0.5 px-1">
                  ⚠ também em {{ conflito(row, row.cells[f]) }}
                </p>
              </td>
              <!-- Não pode -->
              <td class="px-1.5 py-1.5">
                <input :value="row.restricoes" @input="row.restricoes = $event.target.value"
                       type="text" placeholder="—" :disabled="!editavel"
                       class="w-full min-w-[140px] rounded-md border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-700 text-gray-700 dark:text-slate-200 text-xs px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-70" />
              </td>
              <!-- Remover linha manual -->
              <td class="px-2 py-1.5 text-center">
                <button v-if="editavel && !row.escala_id" @click="linhas.splice(ri, 1)"
                        class="text-gray-300 dark:text-slate-600 hover:text-red-500 text-lg leading-none" title="Remover linha">×</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- GRADE (mobile) -->
      <div class="lg:hidden space-y-3">
        <div v-for="(row, ri) in linhas" :key="ri"
             class="border border-gray-200 dark:border-slate-700 rounded-xl shadow-sm p-4"
             :class="[corLinha(row).fundo || 'bg-white dark:bg-slate-800', corLinha(row).barra, 'border-l-4']">
          <div class="flex items-start justify-between gap-2 mb-3">
            <div>
              <span class="font-bold text-gray-900 dark:text-white">{{ row.dia }}</span>
              <span class="text-xs text-gray-400 dark:text-slate-500 ml-1 capitalize">{{ row.semana }}</span>
              <span v-if="row.vinculo" class="block text-[11px] text-gray-400 dark:text-slate-500">{{ row.vinculo }}</span>
              <span v-if="row.grupo" class="block text-[11px] font-semibold text-violet-600 dark:text-violet-300">{{ row.grupo }}</span>
              <span v-if="row.aviso" class="block text-[11px] font-semibold text-red-600 dark:text-red-400">⚠ {{ row.aviso }}</span>
            </div>
            <button v-if="editavel && !row.escala_id" @click="linhas.splice(ri, 1)"
                    class="text-gray-300 dark:text-slate-600 hover:text-red-500 text-xl leading-none" title="Remover linha">×</button>
          </div>

          <div class="space-y-2.5">
            <div v-for="f in funcoes" :key="f">
              <label class="block text-[11px] font-semibold text-gray-500 dark:text-slate-400 mb-1">{{ f }}</label>
              <select :value="row.cells[f] ?? ''" @change="setCell(row, f, $event.target.value)" :disabled="!editavel"
                      class="w-full rounded-md text-sm font-semibold px-3 py-2 border focus:outline-none focus:ring-2 focus:ring-blue-500"
                      :class="[
                        row.cells[f] ? 'border-transparent' : 'border-dashed border-gray-300 dark:border-slate-500 text-gray-400 dark:text-slate-400 bg-gray-50 dark:bg-slate-700/40',
                        row.sugeridas[f] ? 'ring-2 ring-violet-400 dark:ring-violet-500' : '',
                      ]"
                      :style="cellStyle(row.cells[f])">
                <option value="">+ Escalar</option>
                <template v-if="opcoes[f].outros.length && opcoes[f].aptos.length">
                  <optgroup label="Fazem esta função">
                    <option v-for="m in opcoes[f].aptos" :key="m.id" :value="m.id">{{ rotuloOpcao(row, f, m) }}</option>
                  </optgroup>
                  <optgroup label="Outros do grupo">
                    <option v-for="m in opcoes[f].outros" :key="m.id" :value="m.id">{{ rotuloOpcao(row, f, m) }}</option>
                  </optgroup>
                </template>
                <template v-else>
                  <option v-for="m in opcoes[f].todos" :key="m.id" :value="m.id">{{ rotuloOpcao(row, f, m) }}</option>
                </template>
              </select>
              <p v-if="row.cells[f] && outrasFuncoes(row, f, row.cells[f]).length" class="text-[10px] text-amber-600 dark:text-amber-400 mt-0.5">
                ⚠ também em {{ outrasFuncoes(row, f, row.cells[f]).join(', ') }}
              </p>
              <p v-if="row.cells[f] && conflito(row, row.cells[f])" class="text-[10px] text-red-500 mt-0.5">
                ⚠ também em {{ conflito(row, row.cells[f]) }}
              </p>
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-gray-500 dark:text-slate-400 mb-1">Não pode</label>
              <input :value="row.restricoes" @input="row.restricoes = $event.target.value"
                     type="text" placeholder="—" :disabled="!editavel"
                     class="w-full rounded-md border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-700 text-gray-700 dark:text-slate-200 text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-70" />
            </div>
          </div>
        </div>
      </div>

      <!-- AÇÕES -->
      <div v-if="editavel" class="mt-4 flex flex-wrap items-center gap-3">
        <button @click="salvar" :disabled="salvando"
                class="bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white px-6 py-2.5 rounded-lg text-sm font-semibold shadow-sm transition">
          {{ salvando ? 'Salvando…' : 'Salvar planejamento' }}
        </button>

        <button @click="sugerir" :disabled="sugerindo"
                class="border border-violet-300 dark:border-violet-700 text-violet-700 dark:text-violet-300 hover:bg-violet-50 dark:hover:bg-violet-900/30 disabled:opacity-50 px-4 py-2.5 rounded-lg text-sm font-semibold transition">
          {{ sugerindo ? 'Sugerindo…' : '✨ Sugerir escala' }}
        </button>
        <button @click="listaAberta = !listaAberta"
                class="border border-violet-300 dark:border-violet-700 text-violet-700 dark:text-violet-300 hover:bg-violet-50 dark:hover:bg-violet-900/30 px-4 py-2.5 rounded-lg text-sm font-semibold transition">
          📋 Colar lista
        </button>
        <button v-if="temSugestoes" @click="desfazerSugestao"
                class="text-sm font-semibold text-gray-500 dark:text-slate-400 hover:text-gray-800 dark:hover:text-white px-2 py-2 transition">
          Desfazer sugestão
        </button>

        <div class="flex items-center gap-2">
          <input v-model="novaData" type="date"
                 class="rounded-lg border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-700 text-gray-900 dark:text-white text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500" />
          <button @click="adicionarData" :disabled="!novaData"
                  class="border border-gray-300 dark:border-slate-600 text-gray-700 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 disabled:opacity-50 px-4 py-2 rounded-lg text-sm font-semibold transition">
            + Adicionar data
          </button>
        </div>
      </div>

      <!-- COLAR LISTA -->
      <div v-if="editavel && listaAberta"
           class="mt-4 p-4 rounded-xl border bg-violet-50 dark:bg-violet-900/20 border-violet-200 dark:border-violet-800">
        <label for="lista-escala" class="block text-sm font-semibold text-violet-900 dark:text-violet-100">Cole a escala do mês</label>
        <p class="text-xs text-violet-800/80 dark:text-violet-200/80 mt-0.5">
          Pode ser a mensagem do WhatsApp do jeito que está. A IA acha as datas e as pessoas e preenche a grade. Se a mensagem traz outros grupos junto, entra só a parte deste. Nada é salvo antes de você revisar.
        </p>
        <textarea id="lista-escala" v-model="textoLista" rows="8"
                  placeholder="1º domingo (06/12)&#10;Menores- Nati e Ju&#10;Maiores- Josi"
                  class="mt-3 w-full rounded-lg border border-violet-200 dark:border-violet-800 bg-white dark:bg-slate-800 text-gray-900 dark:text-white text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-violet-500"></textarea>
        <div class="mt-3 flex flex-wrap items-center gap-3">
          <button @click="lerLista" :disabled="lendoLista || !textoLista.trim()"
                  class="bg-violet-600 hover:bg-violet-700 disabled:opacity-50 text-white px-5 py-2 rounded-lg text-sm font-semibold shadow-sm transition">
            {{ lendoLista ? 'Lendo…' : 'Preencher a grade' }}
          </button>
          <button @click="listaAberta = false"
                  class="text-sm font-semibold text-gray-500 dark:text-slate-400 hover:text-gray-800 dark:hover:text-white px-2 py-2 transition">
            Fechar
          </button>
        </div>
      </div>

      <!-- RESULTADO DA SUGESTÃO -->
      <div v-if="sugestao"
           class="mt-4 p-4 rounded-xl border text-sm"
           :class="sugestao.erro
             ? 'bg-red-50 dark:bg-red-900/20 border-red-200 dark:border-red-800 text-red-700 dark:text-red-300'
             : 'bg-violet-50 dark:bg-violet-900/20 border-violet-200 dark:border-violet-800 text-violet-900 dark:text-violet-100'">
        <p class="font-semibold">{{ sugestao.titulo }}</p>
        <template v-if="sugestao.lista">
          <p class="text-xs mt-1 opacity-80">
            Nada foi salvo ainda: as células com borda roxa vieram da lista. Confira e clique em "Salvar planejamento".
          </p>
          <div v-if="sugestao.avisos.length" class="mt-3">
            <p class="text-xs font-semibold">Para conferir à mão:</p>
            <ul class="text-xs mt-1 space-y-0.5">
              <li v-for="(a, i) in sugestao.avisos" :key="i">{{ a }}</li>
            </ul>
          </div>
        </template>
        <template v-else-if="!sugestao.erro">
          <p class="text-xs mt-1 opacity-80">
            Quem serviu menos entra primeiro, sem repetir a pessoa em semanas seguidas quando dá para evitar.
            Nada foi salvo ainda: as células com borda roxa são sugestões.
          </p>
          <div v-if="sugestao.naoPodem.length" class="mt-3">
            <p class="text-xs font-semibold">
              "Não pode" entendido {{ sugestao.ia ? 'pela IA' : 'pelos nomes' }}:
            </p>
            <ul class="text-xs mt-1 space-y-0.5">
              <li v-for="n in sugestao.naoPodem" :key="n.dia">{{ n.dia }}: {{ n.nomes }}</li>
            </ul>
          </div>
          <div v-if="sugestao.semCandidato.length" class="mt-3">
            <p class="text-xs font-semibold">Ficou sem ninguém disponível:</p>
            <ul class="text-xs mt-1 space-y-0.5">
              <li v-for="(c, i) in sugestao.semCandidato" :key="i">{{ c }}</li>
            </ul>
          </div>
        </template>
      </div>

      <!-- RESUMO: quantas vezes cada pessoa está escalada, por dia da semana -->
      <div v-if="membros.length" class="mt-6 bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-xl shadow-sm">
        <div class="px-4 py-3 border-b border-gray-100 dark:border-slate-700/50">
          <h2 class="text-sm font-bold text-gray-900 dark:text-white">Resumo do mês</h2>
          <p class="text-xs text-gray-500 dark:text-slate-400">
            Quantas vezes cada pessoa está escalada, por dia de culto e em eventos. Atualiza enquanto você monta a grade.
            <span v-if="resumo.media">Média: {{ resumo.media }} por pessoa.</span>
          </p>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm border-collapse">
            <thead>
              <tr class="text-left bg-gray-50 dark:bg-slate-900/40">
                <th class="px-3 py-2 font-semibold text-gray-600 dark:text-slate-300 whitespace-nowrap">Pessoa</th>
                <th v-for="c in resumo.colunas" :key="c.wd" class="px-3 py-2 font-semibold text-gray-600 dark:text-slate-300 text-center whitespace-nowrap">{{ c.label }}</th>
                <th class="px-3 py-2 font-semibold text-gray-600 dark:text-slate-300 text-center whitespace-nowrap">Total</th>
                <th class="px-3 py-2 font-semibold text-gray-600 dark:text-slate-300 text-center whitespace-nowrap" title="Escalas nos 90 dias antes deste mês, em qualquer grupo">90 dias antes</th>
                <th class="px-3 py-2 font-semibold text-gray-600 dark:text-slate-300 text-center whitespace-nowrap">Última vez</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in resumo.pessoas" :key="p.id" class="border-t border-gray-100 dark:border-slate-700/50">
                <td class="px-3 py-1.5 whitespace-nowrap">
                  <span class="inline-block rounded-md text-xs font-semibold px-2 py-1" :style="cellStyle(p.id)">{{ p.nome }}</span>
                </td>
                <td v-for="c in resumo.colunas" :key="c.wd" class="px-3 py-1.5 text-center tabular-nums"
                    :class="p.porDia[c.wd] ? 'text-gray-900 dark:text-white' : 'text-gray-300 dark:text-slate-600'">
                  {{ p.porDia[c.wd] || '—' }}
                </td>
                <td class="px-3 py-1.5 text-center tabular-nums font-bold"
                    :class="p.total ? 'text-gray-900 dark:text-white' : 'text-gray-300 dark:text-slate-600'">
                  {{ p.total || '—' }}
                </td>
                <td class="px-3 py-1.5 text-center tabular-nums text-gray-500 dark:text-slate-400">
                  {{ historico[p.id]?.recentes || '—' }}
                </td>
                <td class="px-3 py-1.5 text-center tabular-nums text-gray-500 dark:text-slate-400 whitespace-nowrap">
                  {{ dataCurta(historico[p.id]?.ultima) }}
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="border-t-2 border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-900/40">
                <td class="px-3 py-2 font-semibold text-gray-600 dark:text-slate-300">Total</td>
                <td v-for="c in resumo.colunas" :key="c.wd" class="px-3 py-2 text-center tabular-nums font-semibold text-gray-700 dark:text-slate-200">{{ c.total }}</td>
                <td class="px-3 py-2 text-center tabular-nums font-bold text-gray-900 dark:text-white">{{ resumo.total }}</td>
                <td colspan="2"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </template>

  </AdminLayout>
</template>

<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  grupos:   { type: Array, default: () => [] },
  grupo_id: [Number, String],
  mes:      String,
  label:    String,
  prev:     String,
  next:     String,
  funcoes:  { type: Array, default: () => [] },
  membros:  { type: Array, default: () => [] },
  rows:     { type: Array, default: () => [] },
  ocupados: { type: Object, default: () => ({}) },
  aptos:    { type: Object, default: () => ({}) },
  historico: { type: Object, default: () => ({}) },
  editavel: { type: Boolean, default: false },
  agregado: { type: Boolean, default: false },
})

// Retorna o nome do outro grupo em que a pessoa já está escalada naquela data (ou null)
function conflito(row, memberId) {
  return props.ocupados?.[row.data]?.[Number(memberId)] ?? null
}

// Cópia editável das linhas (cells como objeto reativo)
const linhas = ref(clonar(props.rows))
watch(() => props.rows, (r) => { linhas.value = clonar(r) })

function clonar(rows) {
  return rows.map(r => ({ ...r, cells: { ...(r.cells || {}) }, restricoes: r.restricoes || '', sugeridas: {} }))
}

const salvando = ref(false)
const novaData = ref('')

// Paleta de cores estável por membro
const palette = [
  ['#fee2e2', '#991b1b'], ['#dbeafe', '#1e40af'], ['#dcfce7', '#166534'],
  ['#fef9c3', '#854d0e'], ['#f3e8ff', '#6b21a8'], ['#ffedd5', '#9a3412'],
  ['#cffafe', '#155e75'], ['#fce7f3', '#9d174d'], ['#e0e7ff', '#3730a3'],
  ['#d1fae5', '#065f46'],
]
function corMembro(id) {
  const idx = props.membros.findIndex(m => m.id === Number(id))
  if (idx < 0) return null
  return palette[idx % palette.length]
}
function cellStyle(id) {
  const c = id ? corMembro(id) : null
  if (!c) return { background: 'transparent' }
  return { background: c[0], color: c[1] }
}

// Cor da linha: cada evento do mês ganha uma cor diferente (na ordem em que aparecem)
// e domingo é sempre cinza. A barra na esquerda reforça a cor. Fundos opacos por
// causa da coluna fixa "Dia".
const CORES_EVENTO = [
  { fundo: 'bg-amber-100 dark:bg-amber-950', barra: 'border-l-amber-400' },
  { fundo: 'bg-sky-100 dark:bg-sky-950', barra: 'border-l-sky-400' },
  { fundo: 'bg-rose-100 dark:bg-rose-950', barra: 'border-l-rose-400' },
  { fundo: 'bg-emerald-100 dark:bg-emerald-950', barra: 'border-l-emerald-400' },
  { fundo: 'bg-violet-100 dark:bg-violet-950', barra: 'border-l-violet-400' },
  { fundo: 'bg-orange-100 dark:bg-orange-950', barra: 'border-l-orange-400' },
  { fundo: 'bg-teal-100 dark:bg-teal-950', barra: 'border-l-teal-400' },
  { fundo: 'bg-pink-100 dark:bg-pink-950', barra: 'border-l-pink-400' },
]
const DOMINGO = { fundo: 'bg-gray-100 dark:bg-slate-900', barra: 'border-l-gray-300 dark:border-l-slate-600' }
const SEM_COR = { fundo: '', barra: 'border-l-transparent' }

const corPorEvento = computed(() => {
  const ids = [...new Set(linhas.value.filter(r => r.evento_id).map(r => r.evento_id))]
  return Object.fromEntries(ids.map((id, i) => [id, CORES_EVENTO[i % CORES_EVENTO.length]]))
})

function corLinha(row) {
  if (row.evento_id) return corPorEvento.value[row.evento_id] ?? SEM_COR
  if (new Date(row.data + 'T12:00:00').getDay() === 0) return DOMINGO
  return SEM_COR
}

function setCell(row, funcao, val) {
  delete row.sugeridas[funcao] // mexeu à mão, deixa de ser sugestão
  if (val) row.cells[funcao] = Number(val)
  else delete row.cells[funcao]
}

// Outras funções em que a pessoa já está nesta mesma data (pode, mas avisa)
function outrasFuncoes(row, funcao, memberId) {
  return props.funcoes.filter(f => f !== funcao && Number(row.cells[f]) === Number(memberId))
}

// Texto extra na opção do select: "· ⚠ já em Instagram"
function avisoOpcao(row, funcao, memberId) {
  const avisos = []
  const mesmoDia = outrasFuncoes(row, funcao, memberId)
  if (mesmoDia.length) avisos.push(mesmoDia.join(', '))
  const outroGrupo = conflito(row, memberId)
  if (outroGrupo) avisos.push(outroGrupo)
  return avisos.length ? ` · ⚠ já em ${avisos.join(', ')}` : ''
}

// Resumo: escalas por pessoa em cada dia da semana (só cultos) e em eventos, numa
// coluna à parte. Duas funções na mesma linha contam 1.
const NOMES_DIAS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
const EVENTOS = 'eventos'
const resumo = computed(() => {
  const dias = new Set()
  let temEventos = false
  const contagem = {} // memberId => { diaSemana | 'eventos': n }

  for (const row of linhas.value) {
    let chave
    if (row.evento_id) {
      chave = EVENTOS
      temEventos = true
    } else {
      chave = new Date(row.data + 'T12:00:00').getDay()
      dias.add(chave)
    }
    const pessoas = new Set(Object.values(row.cells).filter(Boolean).map(Number))
    for (const id of pessoas) {
      contagem[id] ??= {}
      contagem[id][chave] = (contagem[id][chave] || 0) + 1
    }
  }

  const chaves = [...[...dias].sort((a, b) => a - b), ...(temEventos ? [EVENTOS] : [])]
  const colunas = chaves.map(chave => ({
    wd: chave,
    label: chave === EVENTOS ? 'Eventos' : NOMES_DIAS[chave],
    total: Object.values(contagem).reduce((s, c) => s + (c[chave] || 0), 0),
  }))

  const pessoas = props.membros.map(m => {
    const porDia = contagem[m.id] || {}
    return { ...m, porDia, total: Object.values(porDia).reduce((s, n) => s + n, 0) }
  })

  const total = pessoas.reduce((s, p) => s + p.total, 0)
  const media = pessoas.length && total
    ? (total / pessoas.length).toLocaleString('pt-BR', { maximumFractionDigits: 1 })
    : null

  return { colunas, pessoas, total, media }
})

// Opções de cada coluna: quem faz a função primeiro, e dentro de cada bloco quem
// tem menos escalas no mês aparece antes.
const opcoes = computed(() => {
  const carga = Object.fromEntries(resumo.value.pessoas.map(p => [p.id, p.total]))
  const todos = [...props.membros].sort((a, b) => (carga[a.id] - carga[b.id]) || a.nome.localeCompare(b.nome))
  return Object.fromEntries(props.funcoes.map(f => {
    const ids = new Set(props.aptos?.[f] ?? [])
    return [f, {
      todos,
      aptos: todos.filter(m => ids.has(m.id)),
      outros: todos.filter(m => !ids.has(m.id)),
    }]
  }))
})

function rotuloOpcao(row, funcao, m) {
  const total = resumo.value.pessoas.find(p => p.id === m.id)?.total ?? 0
  return `${m.nome} (${total}x)${avisoOpcao(row, funcao, m.id)}`
}

function dataCurta(d) {
  return d ? new Date(d + 'T12:00:00').toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) : '—'
}

// Sugestão automática: preenche só as células vazias, como rascunho (não salva).
const sugerindo = ref(false)
const sugestao = ref(null)
const temSugestoes = computed(() => linhas.value.some(r => Object.keys(r.sugeridas).length))

function xsrf() {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)
  return m ? decodeURIComponent(m[1]) : ''
}

async function sugerir() {
  sugerindo.value = true
  sugestao.value = null
  const enviadas = linhas.value
  try {
    const res = await fetch('/admin/planejador/sugerir', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
      body: JSON.stringify({
        grupo_id: props.grupo_id,
        mes: props.mes,
        rows: enviadas.map(r => ({ data: r.data, vinculo: r.vinculo, restricoes: r.restricoes, cells: r.cells })),
      }),
    })
    if (!res.ok) throw new Error()
    const json = await res.json()

    for (const s of json.sugestoes) {
      const row = enviadas[s.linha]
      if (!row || row.cells[s.funcao]) continue
      row.cells[s.funcao] = s.user_id
      row.sugeridas[s.funcao] = true
    }

    const nome = (id) => props.membros.find(m => m.id === id)?.nome ?? '?'
    const n = json.sugestoes.length
    sugestao.value = {
      titulo: n
        ? `${n} ${n === 1 ? 'célula sugerida' : 'células sugeridas'}. Revise e clique em "Salvar planejamento".`
        : 'Nenhuma célula vazia para sugerir.',
      ia: json.ia,
      naoPodem: json.nao_podem.map(x => ({
        dia: `${enviadas[x.linha]?.dia} ${enviadas[x.linha]?.vinculo ?? ''}`.trim(),
        nomes: x.ids.map(nome).join(', '),
      })),
      semCandidato: json.sem_candidato.map(x => `${enviadas[x.linha]?.dia} · ${x.funcao}`),
    }
  } catch {
    sugestao.value = { erro: true, titulo: 'Não deu para sugerir agora. Tente de novo.' }
  } finally {
    sugerindo.value = false
  }
}

function desfazerSugestao() {
  for (const row of linhas.value) {
    for (const [f, s] of Object.entries(row.sugeridas)) {
      if (s?.antes) row.cells[f] = s.antes
      else delete row.cells[f]
    }
    row.sugeridas = {}
  }
  sugestao.value = null
}

function trocar(params) {
  router.get('/admin/planejador', {
    grupo_id: params.grupo_id ?? props.grupo_id,
    mes: params.mes ?? props.mes,
  }, { preserveState: false, preserveScroll: true })
}

function linhaNova(data) {
  const d = new Date(data + 'T12:00:00')
  return {
    escala_id: null,
    data,
    dia: d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }),
    semana: d.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', ''),
    culto_id: null, evento_id: null, vinculo: null,
    restricoes: '', cells: {}, sugeridas: {},
  }
}

function adicionarData() {
  if (!novaData.value) return
  linhas.value.push(linhaNova(novaData.value))
  linhas.value.sort((a, b) => a.data.localeCompare(b.data))
  novaData.value = ''
}

// Lista colada (a mensagem do WhatsApp): a IA diz em qual célula cada pessoa entra
// e a grade é preenchida como rascunho. O que já estava na célula volta no "Desfazer".
const listaAberta = ref(false)
// O texto fica guardado na aba: a mesma mensagem costuma servir para mais de um grupo
const CHAVE_LISTA = 'planejador.lista'
const textoLista = ref(sessionStorage.getItem(CHAVE_LISTA) ?? '')
watch(textoLista, (t) => sessionStorage.setItem(CHAVE_LISTA, t))
const lendoLista = ref(false)

async function lerLista() {
  lendoLista.value = true
  sugestao.value = null
  const enviadas = [...linhas.value]
  try {
    const res = await fetch('/admin/planejador/lista', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
      body: JSON.stringify({
        grupo_id: props.grupo_id,
        mes: props.mes,
        texto: textoLista.value,
        rows: enviadas.map(r => ({ data: r.data, vinculo: r.vinculo })),
      }),
    })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new Error(json.message || '')

    const novas = {} // data => linha criada para uma data que não estava na grade
    let preenchidas = 0
    for (const item of json.itens) {
      let row = item.linha === null ? novas[item.data] : enviadas[item.linha]
      if (!row) {
        row = novas[item.data] = linhas.value[linhas.value.push(linhaNova(item.data)) - 1]
      }
      const antes = row.cells[item.funcao] ?? null
      if (Number(antes) === item.user_id) continue // já estava assim
      // Célula que já era rascunho guarda o valor de antes do rascunho, não o rascunho
      const rascunho = row.sugeridas[item.funcao]
      row.sugeridas[item.funcao] = { antes: rascunho ? (rascunho.antes ?? null) : antes }
      row.cells[item.funcao] = item.user_id
      preenchidas++
    }
    linhas.value.sort((a, b) => a.data.localeCompare(b.data))

    const criadas = Object.keys(novas).length
    sugestao.value = {
      lista: true,
      titulo: json.itens.length
        ? `${preenchidas} ${preenchidas === 1 ? 'célula preenchida' : 'células preenchidas'} pela lista`
          + (criadas ? ` (${criadas} ${criadas === 1 ? 'data nova' : 'datas novas'} na grade).` : '.')
        : 'Não achei nenhuma escala nessa lista.',
      avisos: json.avisos ?? [],
    }
    if (json.itens.length) listaAberta.value = false
  } catch (e) {
    sugestao.value = { erro: true, titulo: e.message || 'Não deu para ler a lista agora. Tente de novo.' }
  } finally {
    lendoLista.value = false
  }
}

function salvar() {
  salvando.value = true
  router.post('/admin/planejador', {
    grupo_id: props.grupo_id,
    rows: linhas.value.map(r => ({
      escala_id: r.escala_id,
      data: r.data,
      culto_id: r.culto_id,
      evento_id: r.evento_id,
      vinculo: r.vinculo,
      restricoes: r.restricoes,
      cells: r.cells,
    })),
  }, {
    preserveScroll: true,
    onFinish: () => { salvando.value = false },
  })
}
</script>
