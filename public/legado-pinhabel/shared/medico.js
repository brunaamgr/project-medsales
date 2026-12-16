// Agenda dos médicos (PB16): cópia de shared/medico.js de agendacirurgica.clinicapinhabel.com.br.
// SaaS: sem chave de API e sem código na URL; quem entra é a pessoa do login, com a permissão do perfil.
const CTX = window.OP_CONTEXTO || {};

const state = {
  cirurgias: [],
  filtros: { preset: 'proximos', de: '', ate: '', busca: '' },
};

async function apiListarCirurgias() {
  const resp = await fetch(CTX.apiUrl, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CTX.csrf || '' },
    body: JSON.stringify({ acao: 'listarAgendaMedicos', dados: {} }),
    credentials: 'same-origin',
  });
  // Sessão do SaaS expirou: volta para o login do sistema.
  if (resp.status === 401 || resp.status === 419) { location.reload(); throw new Error('Sessão expirada'); }
  return resp.json();
}

function dataLocalISO(dt) {
  const y = dt.getFullYear();
  const m = String(dt.getMonth() + 1).padStart(2, '0');
  const dd = String(dt.getDate()).padStart(2, '0');
  return `${y}-${m}-${dd}`;
}

function passaFiltroPreset(cirurgia, preset) {
  if (preset === 'tudo') return true;

  const hoje = new Date();
  const hojeISO = dataLocalISO(hoje);

  if (preset === 'hoje') return cirurgia.data === hojeISO;
  if (preset === 'proximos') return cirurgia.data >= hojeISO;

  const dias = preset === '7dias' ? 7 : preset === '30dias' ? 30 : null;
  if (dias != null) {
    const limite = new Date(hoje);
    limite.setDate(limite.getDate() + dias);
    return cirurgia.data >= hojeISO && cirurgia.data <= dataLocalISO(limite);
  }

  return cirurgia.data >= hojeISO;
}

function aplicarFiltrosERender() {
  const { preset, de, ate, busca } = state.filtros;
  const buscaNorm = norm(busca);

  let filtradas = state.cirurgias.filter(c => {
    if (!passaFiltroPreset(c, preset)) return false;
    if (de && c.data < de) return false;
    if (ate && c.data > ate) return false;
    if (buscaNorm && !norm(c.paciente).includes(buscaNorm)) return false;
    return true;
  });

  filtradas.sort((a, b) => a.data === b.data ? a.horario.localeCompare(b.horario) : a.data.localeCompare(b.data));

  document.getElementById('qtdResultados').textContent = filtradas.length;
  renderLista(filtradas);
}

function renderLista(lista) {
  const cont = document.getElementById('conteudo');
  limparEl(cont);

  if (!lista.length) {
    const empty = el('div', 'empty');
    empty.appendChild(el('div', 'title', 'Nenhuma cirurgia no filtro'));
    empty.appendChild(el('div', 'desc', 'Tente ampliar o período ou limpar os filtros.'));
    cont.appendChild(empty);
    return;
  }

  const wrap = el('div', 'lista');
  const hoje = dataLocalISO(new Date());
  let ultimoDia = '';
  lista.forEach(c => {
    if (c.data !== ultimoDia) {
      ultimoDia = c.data;
      const ehHoje = c.data === hoje;
      const div = el('div', 'divisor-dia' + (ehHoje ? ' hoje' : ''));
      div.appendChild(document.createTextNode(formatarDivisor(c.data)));
      if (ehHoje) {
        const badge = el('span', 'badge', 'Hoje');
        div.appendChild(badge);
      }
      wrap.appendChild(div);
    }
    wrap.appendChild(cardCirurgia(c));
  });
  cont.appendChild(wrap);
}

function cardCirurgia(c) {
  const [, , dia] = c.data.split('-');
  const dataObj = new Date(`${c.data}T00:00:00`);
  const semana = dataObj.toLocaleDateString('pt-BR', { weekday: 'long' });
  const mesNome = dataObj.toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '');
  const telLimpo = (c.telefone || '').replace(/\D/g, '');

  const card = el('div', 'cirurgia-card');

  // Bloco esquerdo: data + horário
  const ladoData = el('div', 'cirurgia-data');
  const blocoData = el('div');
  blocoData.appendChild(el('div', 'mes', mesNome));
  blocoData.appendChild(el('div', 'dia', dia));
  blocoData.appendChild(el('div', 'semana', semana));
  ladoData.appendChild(blocoData);
  ladoData.appendChild(el('div', 'horario', c.horario || '—'));
  card.appendChild(ladoData);

  // Bloco direito: info
  const info = el('div', 'cirurgia-info');
  info.appendChild(el('div', 'paciente', c.paciente || '—'));
  info.appendChild(el('div', 'procedimento', c.procedimento || '—'));
  if (c.descricao) info.appendChild(el('div', 'descricao', c.descricao));
  if (c.observacoes) {
    const obs = el('div', 'observacoes');
    const label = el('span', 'observacoes-label', 'Obs.: ');
    obs.appendChild(label);
    obs.appendChild(document.createTextNode(c.observacoes));
    info.appendChild(obs);
  }

  const meta = el('div', 'cirurgia-meta');
  if (c.hospital) meta.appendChild(metaTag(c.hospital));
  if (c.convenio) meta.appendChild(metaTag(c.convenio));
  if (telLimpo) {
    const tag = el('span', 'meta-tag');
    const link = document.createElement('a');
    link.href = linkWhatsapp(telLimpo);
    link.target = '_blank';
    link.rel = 'noopener';
    link.textContent = c.telefone;
    tag.appendChild(link);
    meta.appendChild(tag);
  }
  info.appendChild(meta);
  card.appendChild(info);

  return card;
}

function metaTag(texto) {
  return el('span', 'meta-tag', texto);
}

async function carregarCirurgias() {
  const cont = document.getElementById('conteudo');
  limparEl(cont);
  cont.appendChild(el('div', 'loading', 'Carregando agenda'));

  try {
    const res = await apiListarCirurgias();
    if (!res.ok) {
      renderErro(cont, 'Erro ao carregar', res.erro || 'Tente novamente.');
      return;
    }
    state.cirurgias = res.cirurgias || [];
    document.getElementById('atualizadoEm').textContent =
      'Atualizado ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    aplicarFiltrosERender();
  } catch (err) {
    renderErro(cont, 'Erro de conexão', 'Não foi possível carregar a agenda.');
  }
}

function renderErro(cont, titulo, descricao) {
  limparEl(cont);
  const empty = el('div', 'empty');
  empty.appendChild(el('div', 'title', titulo));
  const desc = el('div', 'desc', descricao + ' ');
  const btn = el('button', 'btn-limpar', 'Tentar novamente');
  btn.addEventListener('click', carregarCirurgias);
  desc.appendChild(btn);
  empty.appendChild(desc);
  cont.appendChild(empty);
}

function formatarDivisor(dataISO) {
  const d = new Date(`${dataISO}T00:00:00`);
  return d.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' });
}

function setupFiltros() {
  document.querySelectorAll('.preset-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.preset-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      state.filtros.preset = btn.dataset.preset;
      state.filtros.de = '';
      state.filtros.ate = '';
      document.getElementById('filtroDe').value = '';
      document.getElementById('filtroAte').value = '';
      aplicarFiltrosERender();
    });
  });

  document.getElementById('filtroBusca').addEventListener('input', (e) => {
    state.filtros.busca = e.target.value;
    aplicarFiltrosERender();
  });

  const onDateChange = () => {
    state.filtros.de = document.getElementById('filtroDe').value;
    state.filtros.ate = document.getElementById('filtroAte').value;
    if (state.filtros.de || state.filtros.ate) {
      document.querySelectorAll('.preset-btn').forEach(b => b.classList.remove('active'));
      state.filtros.preset = 'tudo';
    }
    aplicarFiltrosERender();
  };
  document.getElementById('filtroDe').addEventListener('change', onDateChange);
  document.getElementById('filtroAte').addEventListener('change', onDateChange);

  document.getElementById('btnLimpar').addEventListener('click', () => {
    state.filtros = { preset: 'proximos', de: '', ate: '', busca: '' };
    document.getElementById('filtroBusca').value = '';
    document.getElementById('filtroDe').value = '';
    document.getElementById('filtroAte').value = '';
    document.querySelectorAll('.preset-btn').forEach(b => b.classList.remove('active'));
    document.querySelector('.preset-btn[data-preset="proximos"]').classList.add('active');
    aplicarFiltrosERender();
  });
}

function el(tag, className, text) {
  const e = document.createElement(tag);
  if (className) e.className = className;
  if (text != null) e.textContent = text;
  return e;
}

function limparEl(node) {
  while (node.firstChild) node.removeChild(node.firstChild);
}

function norm(s) {
  return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
}

function linkWhatsapp(digitos) {
  let n = String(digitos || '').replace(/\D/g, '');
  if ((n.length === 10 || n.length === 11)) n = '55' + n;
  return 'https://wa.me/' + n;
}

function toast(msg, tipo) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.className = 'toast' + (tipo === 'error' ? ' error' : '') + ' show';
  setTimeout(() => t.classList.remove('show'), 3000);
}

document.getElementById('btnAtualizar').addEventListener('click', carregarCirurgias);
setupFiltros();
carregarCirurgias();
