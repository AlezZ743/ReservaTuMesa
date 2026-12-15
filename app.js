const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const stars = n => n ? '★'.repeat(Math.round(n)) + '☆'.repeat(5 - Math.round(n)) + ` ${n}` : 'Sin valoraciones';
const hoy = () => new Date().toISOString().split('T')[0];

async function api(action, params = {}, body) {
  const opt = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {};
  const res = await fetch('api.php?' + new URLSearchParams({ action, ...params }), opt);
  const data = await res.json().catch(() => ({ error: 'Respuesta no válida del servidor' }));
  if (!res.ok) throw new Error(data.error || 'Error');
  return data;
}

/* ---------- Listado ---------- */
async function buscar() {
  try {
    const rs = await api('restaurantes', { q: $('#q').value, cocina: $('#cocina').value, orden: $('#orden').value });
    $('#estado').textContent = rs.length ? `${rs.length} restaurante(s)` : 'No hay resultados.';
    $('#lista').innerHTML = rs.map(r => `
      <article class="card" data-id="${r.id}">
        <div class="banner">${esc(r.emoji)}</div>
        <div class="cuerpo">
          <h3>${esc(r.nombre)}</h3>
          <div class="meta">${esc(r.cocina)} · ${esc(r.ciudad)} · ${'€'.repeat(r.precio)}</div>
          <div class="estrellas">${stars(r.valoracion)} <span class="meta">(${r.num_resenas})</span></div>
          <div>${esc(r.descripcion)}</div>
        </div>
      </article>`).join('');
  } catch (e) { $('#estado').textContent = e.message; }
}
$('#lista').addEventListener('click', e => { const c = e.target.closest('.card'); if (c) abrir(c.dataset.id); });
$('#cocina').onchange = $('#orden').onchange = buscar;
let t; $('#q').oninput = () => { clearTimeout(t); t = setTimeout(buscar, 300); };

/* ---------- Detalle + reserva ---------- */
let rest, hora;
async function abrir(id) {
  rest = await api('restaurante', { id }); hora = null;
  const d = $('#detalle');
  d.innerHTML = `
    <h2>${esc(rest.emoji)} ${esc(rest.nombre)}</h2>
    <div class="estrellas">${stars(rest.valoracion)}</div>
    <p>${esc(rest.descripcion)}</p>
    <p class="meta">📍 ${esc(rest.direccion)}, ${esc(rest.ciudad)}<br>📞 ${esc(rest.telefono)}<br>
      🕒 ${rest.apertura.slice(0,5)} – ${rest.cierre.slice(0,5)} · Aforo por franja: ${rest.aforo}</p>

    <section class="bloque"><h3>Platos destacados</h3><ul class="platos">
      ${rest.platos.map(p => `<li><span>${esc(p.nombre)}</span><b>${(+p.precio).toFixed(2)} €</b></li>`).join('')}</ul></section>

    <section class="bloque"><h3>Reservar</h3>
      <div class="fila">
        <label>Fecha <input type="date" id="r-fecha" min="${hoy()}" value="${hoy()}"></label>
        <label>Personas <input type="number" id="r-pers" min="1" max="12" value="2"></label>
      </div>
      <div class="slots" id="slots"></div>
      <div class="fila">
        <label>Nombre <input id="r-nombre" maxlength="80"></label>
        <label>Teléfono <input id="r-tel" type="tel"></label>
      </div>
      <p class="msg" id="r-msg"></p>
      <div class="botones"><button class="sec" id="x-cerrar">Cerrar</button><button id="r-ok">Confirmar reserva</button></div>
    </section>

    <section class="bloque"><h3>Opiniones</h3>
      ${rest.resenas.map(r => `<div class="resena"><b>${esc(r.autor)} <span class="estrellas">${'★'.repeat(r.puntuacion)}</span></b><span>${esc(r.comentario)}</span></div>`).join('') || '<p class="meta">Aún no hay opiniones.</p>'}
      <h4>Deja tu opinión</h4>
      <div class="fila"><label>Nombre <input id="o-autor" maxlength="60"></label>
        <label>Puntuación <select id="o-punt"><option>5</option><option>4</option><option>3</option><option>2</option><option>1</option></select></label></div>
      <label>Comentario <textarea id="o-com" rows="2" maxlength="300"></textarea></label>
      <p class="msg" id="o-msg"></p>
      <div class="botones"><button id="o-ok">Publicar opinión</button></div>
    </section>`;
  d.showModal();
  $('#x-cerrar').onclick = () => d.close();
  $('#r-fecha').onchange = $('#r-pers').onchange = cargarSlots;
  $('#r-ok').onclick = reservar;
  $('#o-ok').onclick = opinar;
  cargarSlots();
}

async function cargarSlots() {
  hora = null;
  const pers = +$('#r-pers').value || 1;
  try {
    const sl = await api('disponibilidad', { id: rest.id, fecha: $('#r-fecha').value });
    $('#slots').innerHTML = sl.map(s => `<button type="button" class="slot" data-h="${s.hora}" ${s.libres < pers ? 'disabled' : ''}>${s.hora}<small>${s.libres} libres</small></button>`).join('');
  } catch (e) { $('#slots').textContent = e.message; }
}
document.addEventListener('click', e => {
  const b = e.target.closest('.slot'); if (!b || b.disabled) return;
  document.querySelectorAll('.slot').forEach(x => x.classList.remove('sel'));
  b.classList.add('sel'); hora = b.dataset.h;
});

function msg(el, texto, ok) { el.textContent = texto; el.className = 'msg ' + (ok ? 'ok' : 'err'); }

async function reservar() {
  if (!hora) return msg($('#r-msg'), 'Elige una hora', false);
  try {
    const r = await api('reservar', {}, { restaurante_id: rest.id, fecha: $('#r-fecha').value, hora,
      personas: $('#r-pers').value, nombre: $('#r-nombre').value, telefono: $('#r-tel').value });
    msg($('#r-msg'), `¡Reserva confirmada! Tu código es ${r.codigo} (guárdalo para cancelar)`, true);
    cargarSlots();
  } catch (e) { msg($('#r-msg'), e.message, false); }
}

async function opinar() {
  try {
    await api('resena', {}, { restaurante_id: rest.id, autor: $('#o-autor').value, puntuacion: $('#o-punt').value, comentario: $('#o-com').value });
    await abrir(rest.id); buscar();
  } catch (e) { msg($('#o-msg'), e.message, false); }
}

/* ---------- Cancelar ---------- */
$('#btn-mi-reserva').onclick = () => { $('#c-msg').textContent = ''; $('#d-cancelar').showModal(); };
$('#c-cerrar').onclick = () => $('#d-cancelar').close();
$('#c-ok').onclick = async () => {
  try { await api('cancelar', {}, { codigo: $('#c-codigo').value, telefono: $('#c-tel').value }); msg($('#c-msg'), 'Reserva cancelada', true); }
  catch (e) { msg($('#c-msg'), e.message, false); }
};

buscar();
