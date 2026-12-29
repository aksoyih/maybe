const $ = id => document.getElementById(id);
const form = $('ask'), line = $('line'), canvas = $('dots'), c = canvas.getContext('2d'), result = document.querySelector('.result');
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const EDGE = 14; // half the slider's thumb: its centre never gets closer to the sides
let probability = 0.972; // what the model said about the text the page starts with
let shown = 0, frame = 0;

// 1,000 dots fill up column by column, so where the amber ends is the probability
function draw() {
  const w = canvas.clientWidth, h = canvas.clientHeight, scale = Math.min(2, devicePixelRatio || 1);
  const rows = w < 560 ? 25 : 20, columns = 1000 / rows, step = (w - 2 * EDGE) / columns, down = h / rows;
  canvas.width = w * scale; canvas.height = h * scale;
  c.scale(scale, scale);
  const size = Math.min(step, down);
  for (let i = 0; i < 1000; i++) {
    const on = Math.min(1, Math.max(0, shown * 1000 - i)), column = Math.floor(i / rows);
    c.fillStyle = on ? '#ffa033' : '#867c70';
    c.beginPath();
    c.arc(EDGE + (column + .5) * step, h - (i % rows + .5) * down, size * (on ? .36 : .13), 0, 7);
    c.fill();
  }
  const x = EDGE + line.value / 100 * (w - 2 * EDGE);
  c.fillStyle = '#0e0b09'; c.fillRect(x - 4, 0, 8, h);
  c.fillStyle = '#f3eadc'; c.fillRect(x - 1, 0, 2, h);
}

function move() {
  cancelAnimationFrame(frame);
  const from = shown, start = performance.now();
  const tick = now => {
    const t = calm.matches ? 1 : Math.min(1, (now - start) / 700);
    shown = from + (probability - from) * (1 - (1 - t) ** 3);
    draw();
    if (t < 1) frame = requestAnimationFrame(tick);
  };
  frame = requestAnimationFrame(tick);
}

function decide() {
  const runs = probability > line.value / 100;
  $('c-line').textContent = (line.value / 100).toFixed(2);
  line.setAttribute('aria-valuetext', `${line.value}%, the condition ${runs ? 'passes' : 'does not pass'}`);
  $('c-yes').textContent = `    // this ${runs ? 'runs' : 'does not run'}`;
  $('c-no').textContent = `    // this ${runs ? 'does not run' : 'runs'}`;
  $('c-yes').classList.toggle('runs', runs);
  $('c-no').classList.toggle('runs', !runs);
}

function show(condition) {
  const percent = probability * 100;
  $('odds').textContent = percent < 1 ? '<1%' : percent > 99 ? '>99%' : `${Math.round(percent)}%`;
  $('c-condition').textContent = condition.replace(/[\\']/g, '\\$&');
  result.classList.remove('stale');
  decide();
  move();
}

async function ask() {
  const button = form.querySelector('[type=submit]'), text = form.text.value.trim(), condition = form.condition.value.trim();
  if (button.disabled) return;
  button.disabled = true;
  $('status').textContent = 'Asking…';
  try {
    const response = await fetch('ask.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ text, condition }), signal: AbortSignal.timeout(15000) });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error);
    probability = data.probability;
    $('status').textContent = '';
    show(condition);
    if (result.getBoundingClientRect().top > innerHeight * .6) result.scrollIntoView({ behavior: calm.matches ? 'auto' : 'smooth' });
  } catch (error) {
    // only the server's own messages are written for visitors
    $('status').textContent = error.constructor === Error && error.message ? error.message : 'The playground could not be reached. Try again in a minute.';
  } finally {
    button.disabled = false;
  }
}

form.addEventListener('submit', e => { e.preventDefault(); ask(); });
form.addEventListener('input', () => result.classList.add('stale')); // the answer belongs to the text before
document.querySelector('.examples').addEventListener('click', e => {
  const { text, condition } = e.target.dataset;
  if (!text) return;
  form.text.value = text;
  form.condition.value = condition;
  result.classList.add('stale');
  ask();
});
line.addEventListener('input', () => { decide(); draw(); });
new ResizeObserver(draw).observe(canvas);
show(form.condition.value);
