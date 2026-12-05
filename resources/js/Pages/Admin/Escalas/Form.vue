<template>
  <AdminLayout>

    <!-- HEADER -->
    <div class="mb-8">
      <p class="text-xs tracking-widest uppercase text-gray-400 dark:text-slate-500 mb-1">
        <Link href="/admin/escalas" class="hover:text-blue-600 dark:hover:text-blue-400">Escalas</Link>
        <span class="mx-1">›</span>
        {{ editando ? 'Editar' : 'Nova' }}
      </p>
      <h1 class="text-3xl font-bold text-gray-900 dark:text-white">
        {{ editando ? 'Editar Escala' : 'Nova Escala' }}
      </h1>
    </div>

    <!-- No computador: dados à esquerda, pessoas e músicas à direita. No celular, uma coluna só. -->
    <form @submit.prevent="submit" class="max-w-6xl grid grid-cols-1 lg:grid-cols-2 gap-x-8 gap-y-6 items-start">

      <!-- COLUNA ESQUERDA: pedido em texto e dados da escala -->
      <div class="space-y-6 min-w-0">

        <!-- DESCREVA A ESCALA: a IA preenche o formulário abaixo (só ao criar) -->
        <div v-if="!editando"
             class="border border-violet-200 dark:border-violet-800 bg-violet-50 dark:bg-violet-900/20 rounded-xl p-4 sm:p-5">
          <label for="pedido-ia" class="block text-sm font-bold text-violet-900 dark:text-violet-100">✨ Descreva a escala</label>
          <p class="text-xs text-violet-800/80 dark:text-violet-200/70 mt-0.5 mb-2">
            Escreva do seu jeito: quando é, quem vai em cada função, quais músicas e em que tom. O formulário é preenchido para você conferir.
          </p>
          <textarea id="pedido-ia" v-model="pedido" rows="4"
                    placeholder="Ex: Domingo à noite. Kelly no vocal, Felipe no violão, João na bateria. Músicas: Oceanos em Ré, Hosana da Nívea e Tu és bom."
                    class="w-full border border-violet-200 dark:border-violet-700 rounded-lg px-4 py-2.5 text-sm
                           bg-white dark:bg-slate-800 text-gray-900 dark:text-white
                           placeholder-gray-400 dark:placeholder-slate-500
                           focus:outline-none focus:ring-2 focus:ring-violet-500"></textarea>
          <div class="mt-2 flex flex-wrap items-center gap-3">
            <button type="button" @click="preencherComIa" :disabled="interpretando || pedido.trim().length < 5"
                    class="bg-violet-600 hover:bg-violet-700 disabled:opacity-50 text-white px-5 py-2 rounded-lg text-sm font-semibold shadow-sm transition">
              {{ interpretando ? 'Lendo o pedido…' : 'Preencher' }}
            </button>
            <p v-if="erroIa" class="text-xs font-semibold text-red-600 dark:text-red-400">{{ erroIa }}</p>
            <p v-else-if="preenchidoPelaIa" class="text-xs font-semibold text-violet-800 dark:text-violet-200">
              Preenchido. Confira abaixo e clique em "Criar Escala".
            </p>
          </div>
          <ul v-if="avisosIa.length" class="mt-3 text-xs text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-800 rounded-lg px-3 py-2 space-y-0.5">
            <li v-for="(a, i) in avisosIa" :key="i">⚠ {{ a }}</li>
          </ul>
        </div>

        <!-- COPIAR DE UMA ESCALA ANTERIOR (só ao criar) -->
        <div v-if="!editando && anterioresVisiveis.length"
             class="border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-800 rounded-xl p-4 sm:p-5">
          <label for="copiar-de" class="block text-sm font-bold text-gray-900 dark:text-white">Copiar de uma escala anterior</label>
          <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5 mb-2">
            Para quando a equipe e as músicas se repetem. Você ajusta o que mudou antes de criar.
          </p>
          <select id="copiar-de" v-model="copiarDeId"
                  class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Selecione...</option>
            <option v-for="e in anterioresVisiveis" :key="e.id" :value="e.id">
              {{ e.data_label }} · {{ e.titulo }}{{ form.grupo_id ? '' : ` · ${e.grupo}` }}
            </option>
          </select>

          <div v-if="copiarDe" class="mt-3 text-xs text-gray-600 dark:text-slate-300 space-y-2">
            <p>
              <span class="font-semibold text-gray-800 dark:text-slate-100">{{ copiarDe.grupo }}</span>
              <template v-if="copiarDe.hora_inicio"> · {{ copiarDe.hora_inicio }} às {{ copiarDe.hora_fim }}</template>
            </p>
            <div v-if="copiarDe.membros.length" class="flex flex-wrap gap-1.5">
              <span v-for="m in copiarDe.membros" :key="m.user_id"
                    class="bg-gray-100 dark:bg-slate-700 rounded-full px-2.5 py-1">
                {{ m.nome }}<span v-if="m.funcao" class="text-gray-400 dark:text-slate-400"> · {{ m.funcao }}</span>
              </span>
            </div>
            <p v-else class="text-gray-400 dark:text-slate-500">Ninguém escalado.</p>
            <p v-if="copiarDe.musicas.length">
              <span class="font-semibold text-gray-800 dark:text-slate-100">Músicas:</span>
              {{ copiarDe.musicas.map(m => m.nome + (m.tom || m.tom_padrao ? ` (${m.tom || m.tom_padrao})` : '')).join(', ') }}
            </p>
            <div class="flex flex-wrap items-center gap-3 pt-1">
              <button type="button" @click="aplicarCopia"
                      class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-semibold shadow-sm transition">
                Aplicar
              </button>
              <span class="text-gray-500 dark:text-slate-400">
                {{ copiaAplicada ? 'Aplicado. Confira e clique em "Criar Escala".' : `A data vai para ${dataCurta(proximaData(copiarDe.data))}.` }}
              </span>
            </div>
          </div>
        </div>

        <!-- Título -->
        <div>
          <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Título *</label>
          <input v-model="form.titulo" type="text" placeholder="Ex: Culto de Domingo - Louvor"
                 class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                        bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                        placeholder-gray-400 dark:placeholder-slate-400
                        focus:outline-none focus:ring-2 focus:ring-blue-500"
                 :class="{ 'border-red-400': form.errors.titulo }" />
          <p v-if="form.errors.titulo" class="mt-1 text-xs text-red-500">{{ form.errors.titulo }}</p>
        </div>

        <!-- Descrição -->
        <div>
          <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Descrição</label>
          <textarea v-model="form.descricao" rows="2" placeholder="Informações adicionais..."
                    class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                           bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                           placeholder-gray-400 dark:placeholder-slate-400
                           focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none" />
        </div>

        <!-- Grupo -->
        <div>
          <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Grupo *</label>
          <select v-model="form.grupo_id"
                  class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:outline-none focus:ring-2 focus:ring-blue-500"
                  :class="{ 'border-red-400': form.errors.grupo_id }">
            <option value="">Selecione o grupo...</option>
            <option v-for="g in grupos" :key="g.id" :value="g.id">{{ g.nome }}</option>
          </select>
          <p v-if="form.errors.grupo_id" class="mt-1 text-xs text-red-500">{{ form.errors.grupo_id }}</p>
        </div>

        <!-- Vínculo (opcional) -->
        <div>
          <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">
            Vínculo <span class="text-gray-400 dark:text-slate-500 font-normal">(opcional)</span>
          </label>

          <div class="inline-flex rounded-lg border border-gray-200 dark:border-slate-600 overflow-hidden mb-2 text-sm">
            <button type="button" @click="setTipoVinculo('nenhum')"
                    :class="['px-4 py-2 transition', tipoVinculo === 'nenhum'
                      ? 'bg-blue-600 text-white'
                      : 'bg-white dark:bg-slate-700 text-gray-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-600']">
              Nenhum
            </button>
            <button type="button" @click="setTipoVinculo('culto')"
                    :class="['px-4 py-2 border-l border-gray-200 dark:border-slate-600 transition', tipoVinculo === 'culto'
                      ? 'bg-blue-600 text-white'
                      : 'bg-white dark:bg-slate-700 text-gray-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-600']">
              Culto
            </button>
            <button type="button" @click="setTipoVinculo('evento')"
                    :class="['px-4 py-2 border-l border-gray-200 dark:border-slate-600 transition', tipoVinculo === 'evento'
                      ? 'bg-blue-600 text-white'
                      : 'bg-white dark:bg-slate-700 text-gray-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-600']">
              Evento
            </button>
          </div>

          <select v-if="tipoVinculo === 'culto'" v-model="form.culto_id"
                  class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:outline-none focus:ring-2 focus:ring-blue-500"
                  :class="{ 'border-red-400': form.errors.culto_id }">
            <option value="">Selecione o culto...</option>
            <option v-for="c in cultos" :key="c.id" :value="c.id">{{ c.label }}</option>
          </select>

          <select v-if="tipoVinculo === 'evento'" v-model="form.evento_id"
                  class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:outline-none focus:ring-2 focus:ring-blue-500"
                  :class="{ 'border-red-400': form.errors.evento_id }">
            <option value="">Selecione o evento...</option>
            <option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.label }}</option>
          </select>

          <p v-if="form.errors.culto_id" class="mt-1 text-xs text-red-500">{{ form.errors.culto_id }}</p>
          <p v-if="form.errors.evento_id" class="mt-1 text-xs text-red-500">{{ form.errors.evento_id }}</p>
        </div>

        <!-- Data e Horários -->
        <div class="grid grid-cols-3 gap-4">
          <div>
            <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Data *</label>
            <input v-model="form.escala_data" type="date"
                   class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                          bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                          focus:outline-none focus:ring-2 focus:ring-blue-500"
                   :class="{ 'border-red-400': form.errors.data }" />
            <p v-if="form.errors.data" class="mt-1 text-xs text-red-500">{{ form.errors.data }}</p>
          </div>
          <div>
            <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Início *</label>
            <input v-model="form.hora_inicio" type="time"
                   class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                          bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                          focus:outline-none focus:ring-2 focus:ring-blue-500"
                   :class="{ 'border-red-400': form.errors.hora_inicio }" />
            <p v-if="form.errors.hora_inicio" class="mt-1 text-xs text-red-500">{{ form.errors.hora_inicio }}</p>
          </div>
          <div>
            <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Fim *</label>
            <input v-model="form.hora_fim" type="time"
                   class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                          bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                          focus:outline-none focus:ring-2 focus:ring-blue-500"
                   :class="{ 'border-red-400': form.errors.hora_fim }" />
            <p v-if="form.errors.hora_fim" class="mt-1 text-xs text-red-500">{{ form.errors.hora_fim }}</p>
          </div>
        </div>

        <!-- Status (apenas ao editar) -->
        <div v-if="editando">
          <label class="block text-sm font-semibold text-gray-700 dark:text-slate-300 mb-1.5">Status</label>
          <select v-model="form.status"
                  class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-4 py-2.5 text-sm
                         bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                         focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="pendente">Pendente</option>
            <option value="confirmada">Confirmada</option>
            <option value="em_andamento">Em andamento</option>
            <option value="concluida">Concluída</option>
            <option value="cancelada">Cancelada</option>
          </select>
        </div>
      </div>

      <!-- COLUNA DIREITA: quem serve e o que será tocado -->
      <div class="space-y-6 min-w-0">
        <div v-if="!form.grupo_id"
             class="border border-dashed border-gray-300 dark:border-slate-600 rounded-xl px-5 py-10 text-center text-sm text-gray-400 dark:text-slate-500">
          Escolha o grupo para escalar as pessoas.
        </div>

        <!-- MEMBROS -->
        <div v-if="form.grupo_id" class="border border-gray-200 dark:border-slate-600 rounded-xl overflow-hidden">
          <div class="bg-gray-50 dark:bg-slate-700 px-5 py-3 border-b border-gray-200 dark:border-slate-600 flex items-center justify-between">
            <p class="text-sm font-semibold text-gray-700 dark:text-slate-300">Membros do Grupo</p>
            <p class="text-xs text-gray-400 dark:text-slate-500">{{ membrosDoGrupo.length }} disponíveis</p>
          </div>

          <div v-if="membrosDoGrupo.length" class="divide-y divide-gray-50 dark:divide-slate-700">
            <div v-for="membro in membrosDoGrupo" :key="membro.id"
                 class="flex flex-wrap sm:flex-nowrap items-center gap-x-4 gap-y-2 px-4 sm:px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition">
              <input :id="`m-${membro.id}`" type="checkbox"
                     :checked="isEscalado(membro.id)"
                     @change="toggleMembro(membro.id)"
                     class="w-4 h-4 rounded border-gray-300 dark:border-slate-500 text-blue-600 focus:ring-blue-500 cursor-pointer" />
              <label :for="`m-${membro.id}`" class="flex-1 min-w-0 cursor-pointer">
                <span class="text-sm font-medium text-gray-800 dark:text-slate-200">{{ membro.name }}</span>
              </label>
              <div v-if="isEscalado(membro.id)" class="flex items-center gap-2 w-full sm:w-auto pl-8 sm:pl-0">
                <input v-model="funcaoDoMembro(membro.id).funcao"
                       :list="`funcoes-grupo-${form.grupo_id}`"
                       type="text" placeholder="Função..." maxlength="100"
                       class="border border-gray-200 dark:border-slate-600 rounded px-3 py-1.5 text-xs flex-1 sm:flex-none sm:w-40
                              bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                              placeholder-gray-400 dark:placeholder-slate-400
                              focus:outline-none focus:ring-1 focus:ring-blue-500" />
                <button type="button" @click="abrirNovaFuncao"
                        :title="`Adicionar nova função ao grupo`"
                        class="text-xs font-bold text-gray-400 dark:text-slate-500 hover:text-blue-600 dark:hover:text-blue-400 w-7 h-7 rounded hover:bg-blue-50 dark:hover:bg-blue-900/20 transition">
                  +
                </button>
              </div>
            </div>
          </div>

          <!-- DATALIST global de funções do grupo atual -->
          <datalist v-if="form.grupo_id" :id="`funcoes-grupo-${form.grupo_id}`">
            <option v-for="f in funcoesDoGrupoAtual" :key="f.id" :value="f.nome" />
          </datalist>

          <div v-else class="px-5 py-6 text-sm text-gray-400 dark:text-slate-500 text-center">
            Nenhum membro associado a este grupo ainda.
          </div>
        </div>

        <!-- MÚSICAS (setlist já na criação, vindo do pedido) -->
        <div v-if="!editando && setlistLocal.length" class="border border-gray-200 dark:border-slate-600 rounded-xl overflow-hidden">
          <div class="bg-gray-50 dark:bg-slate-700 px-5 py-3 border-b border-gray-200 dark:border-slate-600 flex items-center justify-between">
            <p class="text-sm font-semibold text-gray-700 dark:text-slate-300">Músicas</p>
            <p class="text-xs text-gray-400 dark:text-slate-500">{{ setlistLocal.length }} no setlist</p>
          </div>
          <div class="divide-y divide-gray-50 dark:divide-slate-700">
            <div v-for="(m, i) in setlistLocal" :key="i" class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 gap-y-2 px-4 sm:px-5 py-3">
              <span class="text-xs font-bold text-gray-400 dark:text-slate-500 w-5 text-right">{{ i + 1 }}</span>
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-800 dark:text-slate-200 truncate">
                  {{ m.nome }}
                  <span v-if="!m.musica_id" class="ml-1 align-middle text-[10px] font-bold uppercase tracking-wide text-amber-700 dark:text-amber-300 bg-amber-100 dark:bg-amber-900/40 px-1.5 py-0.5 rounded">nova</span>
                </p>
                <p class="text-xs text-gray-400 dark:text-slate-500 truncate">
                  <template v-if="m.artista">{{ m.artista }}</template>
                  <template v-if="!m.musica_id">{{ m.artista ? ' · ' : '' }}será cadastrada só com o nome</template>
                </p>
              </div>
              <input v-model="m.tom" type="text" maxlength="10" :placeholder="m.tom_padrao ? `Tom (${m.tom_padrao})` : 'Tom'"
                     class="border border-gray-200 dark:border-slate-600 rounded px-3 py-1.5 text-xs w-24
                            bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                            placeholder-gray-400 dark:placeholder-slate-400
                            focus:outline-none focus:ring-1 focus:ring-blue-500" />
              <button type="button" @click="setlistLocal.splice(i, 1)" title="Tirar do setlist"
                      class="text-gray-300 dark:text-slate-600 hover:text-red-500 text-lg leading-none w-7 h-7">×</button>
            </div>
          </div>
          <p v-if="!grupoAtual?.tem_musicas" class="px-5 py-2 text-xs text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-900/20">
            Este grupo não usa músicas, então o setlist não será salvo.
          </p>
        </div>
      </div>

      <!-- AÇÕES -->
      <div class="flex gap-3 pt-2 lg:col-span-2">
        <button type="submit" :disabled="form.processing"
                class="bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white px-6 py-2.5 rounded-lg text-sm font-semibold shadow-sm transition">
          {{ editando ? 'Salvar alterações' : 'Criar Escala' }}
        </button>
        <Link href="/admin/escalas"
              class="px-6 py-2.5 text-sm font-semibold text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-lg transition">
          Cancelar
        </Link>
      </div>

    </form>

    <!-- MODAL: nova função do grupo -->
    <div v-if="modalNovaFuncao" class="fixed inset-0 bg-black/40 flex items-center justify-center z-50">
      <div class="bg-white dark:bg-slate-800 rounded-xl p-6 shadow-xl max-w-sm w-full mx-4">
        <h3 class="font-bold text-gray-900 dark:text-white mb-1">Nova função do grupo</h3>
        <p class="text-xs text-gray-500 dark:text-slate-400 mb-4">
          Fica salva no grupo e aparece como sugestão nas próximas escalas.
        </p>
        <input v-model="novaFuncaoNome" type="text" placeholder="Ex: Vocal, Guitarra, Bateria..." maxlength="100"
               @keyup.enter="salvarNovaFuncao"
               class="w-full border border-gray-200 dark:border-slate-600 rounded-lg px-3 py-2 text-sm mb-2
                      bg-white dark:bg-slate-700 text-gray-900 dark:text-white
                      placeholder-gray-400 dark:placeholder-slate-400
                      focus:outline-none focus:ring-2 focus:ring-blue-500"
               :class="{ 'border-red-400': novaFuncaoErro }" />
        <p v-if="novaFuncaoErro" class="text-xs text-red-500 mb-2">{{ novaFuncaoErro }}</p>
        <div class="flex gap-3 justify-end mt-4">
          <button type="button" @click="fecharNovaFuncao"
                  class="px-4 py-2 text-sm font-semibold text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-lg transition">
            Cancelar
          </button>
          <button type="button" @click="salvarNovaFuncao"
                  :disabled="!novaFuncaoNome.trim() || salvandoNovaFuncao"
                  class="px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 rounded-lg transition">
            Adicionar
          </button>
        </div>
      </div>
    </div>

  </AdminLayout>
</template>

<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch, onMounted } from 'vue'

const props = defineProps({
  grupos:  Array,
  cultos:  { type: Array, default: () => [] },
  eventos: { type: Array, default: () => [] },
  anteriores: { type: Array, default: () => [] },
  escala:  Object,
})

const editando = computed(() => !!props.escala)

const form = useForm({
  titulo:       props.escala?.titulo      ?? '',
  descricao:    props.escala?.descricao   ?? '',
  escala_data:  props.escala?.data        ?? '',
  hora_inicio:  props.escala?.hora_inicio ?? '',
  hora_fim:     props.escala?.hora_fim    ?? '',
  status:       props.escala?.status      ?? 'pendente',
  grupo_id:     props.escala?.grupo_id    ?? '',
  culto_id:     props.escala?.culto_id    ?? '',
  evento_id:    props.escala?.evento_id   ?? '',
  membros:      props.escala?.membros     ?? [],
})

const tipoVinculo = ref(
  props.escala?.culto_id ? 'culto'
    : props.escala?.evento_id ? 'evento'
    : 'nenhum'
)

function setTipoVinculo(tipo) {
  tipoVinculo.value = tipo
  if (tipo !== 'culto')  form.culto_id  = ''
  if (tipo !== 'evento') form.evento_id = ''
}

const membrosLocal = reactive(
  (props.escala?.membros ?? []).map(m => ({ user_id: m.user_id, funcao: m.funcao ?? '' }))
)

// "Descreva a escala": a IA devolve os campos e a pessoa confere antes de criar.
// Nada é salvo aqui. O setlist só existe na criação (depois é editado na página da escala).
const pedido = ref('')
const interpretando = ref(false)
const erroIa = ref('')
const avisosIa = ref([])
const preenchidoPelaIa = ref(false)
const setlistLocal = reactive([])

function xsrf() {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)
  return m ? decodeURIComponent(m[1]) : ''
}

// "Copiar de uma escala anterior": mesma equipe e músicas, na próxima data do mesmo dia da semana.
const copiarDeId = ref('')
const copiaAplicada = ref(false)

const anterioresVisiveis = computed(() =>
  form.grupo_id ? props.anteriores.filter(e => e.grupo_id === Number(form.grupo_id)) : props.anteriores)

const copiarDe = computed(() => props.anteriores.find(e => e.id === Number(copiarDeId.value)) ?? null)
watch(copiarDeId, () => { copiaAplicada.value = false })

// Primeira data, de hoje em diante, que cai no mesmo dia da semana da escala copiada
function proximaData(dataOriginal) {
  const alvo = new Date(dataOriginal + 'T12:00:00').getDay()
  const d = new Date()
  d.setHours(12, 0, 0, 0)
  while (d.getDay() !== alvo) d.setDate(d.getDate() + 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function dataCurta(d) {
  return new Date(d + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: '2-digit' })
}

function aplicarCopia() {
  const e = copiarDe.value
  if (!e) return
  form.grupo_id = e.grupo_id
  form.titulo = e.titulo
  form.descricao = e.descricao ?? ''
  form.escala_data = proximaData(e.data)
  form.hora_inicio = e.hora_inicio
  form.hora_fim = e.hora_fim
  // Evento não é copiado: o de uma semana passada já aconteceu
  setTipoVinculo(e.culto_id ? 'culto' : 'nenhum')
  form.culto_id = e.culto_id ?? ''
  membrosLocal.splice(0, membrosLocal.length, ...e.membros.map(m => ({ user_id: m.user_id, funcao: m.funcao ?? '' })))
  setlistLocal.splice(0, setlistLocal.length, ...e.musicas.map(m => ({ ...m, tom: m.tom ?? '' })))
  copiaAplicada.value = true
}

async function preencherComIa() {
  interpretando.value = true
  erroIa.value = ''
  avisosIa.value = []
  preenchidoPelaIa.value = false
  try {
    const res = await fetch('/admin/escalas/interpretar', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
      body: JSON.stringify({ texto: pedido.value, grupo_id: form.grupo_id || null }),
    })
    const r = await res.json().catch(() => ({}))
    if (!res.ok) {
      erroIa.value = r.message ?? 'Não deu para ler o pedido. Tente de novo ou preencha à mão.'
      return
    }

    // Só sobrescreve o que a IA entendeu. O que ela deixou em branco fica como estava.
    if (r.grupo_id) form.grupo_id = r.grupo_id
    if (r.titulo) form.titulo = r.titulo
    if (r.descricao) form.descricao = r.descricao
    if (r.data) form.escala_data = r.data
    if (r.hora_inicio) form.hora_inicio = r.hora_inicio
    if (r.hora_fim) form.hora_fim = r.hora_fim
    if (r.culto_id) { setTipoVinculo('culto'); form.culto_id = r.culto_id }
    else if (r.evento_id) { setTipoVinculo('evento'); form.evento_id = r.evento_id }

    if (r.membros?.length) {
      membrosLocal.splice(0, membrosLocal.length, ...r.membros.map(m => ({ user_id: m.user_id, funcao: m.funcao ?? '' })))
    }
    setlistLocal.splice(0, setlistLocal.length, ...(r.musicas ?? []).map(m => ({ ...m, tom: m.tom ?? '' })))

    const faltando = []
    if (!form.grupo_id) faltando.push('o grupo')
    if (!form.escala_data) faltando.push('a data')
    if (!form.hora_inicio || !form.hora_fim) faltando.push('o horário')
    avisosIa.value = [
      ...(r.avisos ?? []),
      ...(faltando.length ? [`Faltou entender ${faltando.join(', ')}. Preencha abaixo.`] : []),
    ]
    preenchidoPelaIa.value = true
  } catch {
    erroIa.value = 'Não deu para ler o pedido. Tente de novo ou preencha à mão.'
  } finally {
    interpretando.value = false
  }
}

// Auto-seleciona o grupo quando há apenas uma opção (ex: líder com um único grupo)
onMounted(() => {
  if (!editando.value && !form.grupo_id && props.grupos?.length === 1) {
    form.grupo_id = props.grupos[0].id
  }
})

const grupoAtual = computed(() =>
  props.grupos?.find(g => g.id === Number(form.grupo_id)) ?? null,
)

const membrosDoGrupo = computed(() => grupoAtual.value?.membros ?? [])

const funcoesDoGrupoAtual = computed(() => grupoAtual.value?.funcoes ?? [])

const modalNovaFuncao = ref(false)
const novaFuncaoNome = ref('')
const novaFuncaoErro = ref('')
const salvandoNovaFuncao = ref(false)

function abrirNovaFuncao() {
  if (!form.grupo_id) return
  novaFuncaoNome.value = ''
  novaFuncaoErro.value = ''
  modalNovaFuncao.value = true
}

function fecharNovaFuncao() {
  modalNovaFuncao.value = false
  novaFuncaoNome.value = ''
  novaFuncaoErro.value = ''
}

function salvarNovaFuncao() {
  const nome = novaFuncaoNome.value.trim()
  if (!nome || !form.grupo_id) return
  salvandoNovaFuncao.value = true
  novaFuncaoErro.value = ''
  router.post(`/admin/grupos/${form.grupo_id}/funcoes`,
    { nome },
    {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => { fecharNovaFuncao() },
      onError: (errors) => { novaFuncaoErro.value = errors.nome ?? 'Erro ao adicionar função.' },
      onFinish: () => { salvandoNovaFuncao.value = false },
    },
  )
}

function isEscalado(userId) {
  return membrosLocal.some(m => m.user_id === userId)
}

function funcaoDoMembro(userId) {
  return membrosLocal.find(m => m.user_id === userId) ?? {}
}

function toggleMembro(userId) {
  const idx = membrosLocal.findIndex(m => m.user_id === userId)
  if (idx >= 0) {
    membrosLocal.splice(idx, 1)
  } else {
    membrosLocal.push({ user_id: userId, funcao: '' })
  }
}

function submit() {
  form.membros = membrosLocal.map(m => ({ user_id: m.user_id, funcao: m.funcao || null }))
  form.transform(d => ({
    titulo:      d.titulo,
    descricao:   d.descricao,
    data:        d.escala_data,
    hora_inicio: d.hora_inicio,
    hora_fim:    d.hora_fim,
    status:      d.status,
    grupo_id:    d.grupo_id,
    culto_id:    d.culto_id  || null,
    evento_id:   d.evento_id || null,
    membros:     d.membros,
    ...(editando.value ? {} : {
      setlist: setlistLocal.map(m => ({ musica_id: m.musica_id, nome: m.nome, artista: m.artista, tom: m.tom || null })),
    }),
  }))
  if (editando.value) {
    form.put(`/admin/escalas/${props.escala.id}`)
  } else {
    form.post('/admin/escalas')
  }
}
</script>
