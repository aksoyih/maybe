const $ = id => document.getElementById(id);
const form = $('ask'), line = $('line'), canvas = $('dots'), c = canvas.getContext('2d'), result = document.querySelector('.result');
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const EDGE = 14; // half the slider's thumb: its centre never gets closer to the sides
const COMPLAINT = 'The shoes arrived with a broken sole. I want my money back today.';
// Each tab keeps its own text, line and answer. These first answers are what the model said about these texts.
const tabs = {
  is: { label: 'If this text', text: form.text.value, line: 80, answer: 0.972, hint: $('hint').textContent },
  each: { label: 'Is this text angry? Does it ask for a refund?', text: COMPLAINT, line: 80, answer: { angry: 0.964, refund: 0.996 }, hint: 'Two answers from one request. The line decides about the refund.' },
  which: { label: 'Which team should handle this text?', text: COMPLAINT, line: 60, answer: { key: 'returns', probabilities: { returns: 0.998, billing: 0.002 } }, hint: 'If the best option stays below the line, a person gets the text.' },
  rate: { label: 'How urgent is this text?', text: COMPLAINT, line: 0, answer: { value: 1.993, level: 'Today' }, hint: '' },
};
const LEVELS = ['Can wait', 'This week', 'Today'];
let mode = 'is', probability = tabs.is.answer;
let shown = 0, frame = 0;

// 1,000 dots fill up column by column, so where the amber ends is the probability
function draw() {
  if (!canvas.clientWidth) return; // another tab is open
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

const percent = p => p < .01 ? '<1%' : p > .99 ? '>99%' : `${Math.round(p * 100)}%`;

function headline(big, small) {
  $('odds').textContent = big;
  $('meaning').textContent = small;
  $('odds').parentElement.classList.toggle('word', !big.endsWith('%'));
}

// everything that depends on where the line is
function decide() {
  const { answer } = tabs[mode], at = line.value / 100, number = at.toFixed(2);
  $('bars').style.setProperty('--line-at', at);
  let passes = probability > at;
  if (mode === 'is') {
    $('c-line').textContent = number;
    $('c-yes').textContent = `    // this ${passes ? 'runs' : 'does not run'}`;
    $('c-no').textContent = `    // this ${passes ? 'does not run' : 'runs'}`;
    $('c-yes').classList.toggle('runs', passes);
    $('c-no').classList.toggle('runs', !passes);
  } else if (mode === 'each') {
    passes = answer.refund > at;
    $('e-line').textContent = number;
    $('e-yes').textContent = `    // this ${passes ? 'runs' : 'does not run'}`;
    $('e-yes').classList.toggle('runs', passes);
  } else if (mode === 'which') {
    const best = answer.probabilities[answer.key];
    passes = best > at;
    $('w-line').textContent = number;
    $('w-team').textContent = passes ? answer.key : 'a person';
    headline(passes ? answer.key : 'a person', passes ? percent(best) : 'not sure enough');
  }
  line.setAttribute('aria-valuetext', `${line.value}%, the ${mode === 'which' ? 'best option' : 'condition'} ${passes ? 'passes' : 'does not pass'}`);
}

// rows of [name, probability], kept in place so that they can move to a new answer
function bars(rows, top) {
  const box = $('bars');
  if (box.dataset.mode !== mode) {
    box.innerHTML = rows.map(() => '<div><p><span></span><span></span></p><div class="strip" style="--p:0"></div></div>').join('');
    if (mode === 'rate') box.innerHTML = `<div><div class="strip" style="--p:0"></div><p class="levels">${LEVELS.map(level => `<span>${level}</span>`).join('')}</p></div>`;
    box.dataset.mode = mode;
    box.offsetWidth; // start from empty
  }
  box.classList.toggle('lined', mode !== 'rate');
  [...box.children].forEach((row, i) => {
    const [name, p] = rows[i], words = row.querySelectorAll('span');
    row.querySelector('.strip').style.setProperty('--p', p);
    if (mode === 'rate') return words.forEach(word => word.classList.toggle('top', word.textContent === top));
    words[0].textContent = name;
    words[1].textContent = percent(p);
    words[0].parentElement.classList.toggle('top', name === top);
  });
}

function show() {
  const { answer } = tabs[mode];
  result.classList.remove('stale');
  if (mode === 'is') {
    probability = answer;
    headline(percent(answer), 'likely');
    $('c-condition').textContent = form.condition.value.trim().replace(/[\\']/g, '\\$&');
    move();
  } else if (mode === 'each') {
    headline(percent(answer.refund), 'a refund request');
    bars(Object.entries(answer), 'refund');
  } else if (mode === 'which') {
    bars(Object.entries(answer.probabilities), answer.key);
  } else {
    headline(answer.level, '');
    $('r-level').textContent = answer.level;
    $('hint').textContent = `${answer.value.toFixed(1)} on a scale from 0 to 2. The closest level wins.`;
    bars([['', answer.value / 2]], answer.level);
  }
  decide();
}

function open(next) {
  Object.assign(tabs[mode], { text: form.text.value, line: line.value, stale: result.classList.contains('stale') });
  mode = next;
  const tab = tabs[mode];
  for (const part of document.querySelectorAll('[data-for]')) part.hidden = !part.dataset.for.split(' ').includes(mode);
  form.condition.disabled = mode !== 'is';
  $('ask-label').textContent = tab.label;
  $('hint').textContent = tab.hint;
  $('status').textContent = '';
  form.text.value = tab.text;
  line.value = tab.line;
  show();
  result.classList.toggle('stale', !!tab.stale);
}

async function ask() {
  const button = form.querySelector('[type=submit]'), text = form.text.value.trim(), condition = form.condition.value.trim(), asked = mode;
  if (button.disabled) return;
  button.disabled = true;
  $('status').textContent = 'Asking…';
  try {
    const pause = new Promise(done => setTimeout(done, 500 + Math.random() * 400)); // remembered answers come at the pace of new ones
    const response = await fetch('ask.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ mode, text, condition }), signal: AbortSignal.timeout(15000) });
    const data = await response.json();
    await pause;
    if (!response.ok) throw new Error(data.error);
    tabs[asked].answer = data.answer;
    tabs[asked].stale = false;
    if (asked !== mode) return; // the visitor opened another tab meanwhile
    $('status').textContent = '';
    show();
    if (result.getBoundingClientRect().top > innerHeight * .6) result.scrollIntoView({ behavior: calm.matches ? 'auto' : 'smooth' });
  } catch (error) {
    // only the server's own messages are written for visitors
    $('status').textContent = error.constructor === Error && error.message ? error.message : 'The playground could not be reached. Try again in a minute.';
  } finally {
    button.disabled = false;
  }
}

form.addEventListener('submit', e => { e.preventDefault(); ask(); });
form.addEventListener('input', e => e.target.name === 'mode' ? open(e.target.value) : result.classList.add('stale')); // the answer belongs to the text before
document.querySelector('.examples').addEventListener('click', e => {
  const { text, condition } = e.target.dataset;
  if (!text) return;
  form.text.value = text;
  if (condition) form.condition.value = condition;
  result.classList.add('stale');
  ask();
});
line.addEventListener('input', () => { decide(); draw(); });
new ResizeObserver(draw).observe(canvas);
show();
// the project page makes its frame as tall as the open tab
if (self !== top) new ResizeObserver(() => parent.postMessage({ maybeHeight: document.body.offsetHeight }, 'https://halukaksoy.dev')).observe(document.body);
