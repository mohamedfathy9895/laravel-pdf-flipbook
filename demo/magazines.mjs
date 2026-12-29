// Two short magazines, written and drawn for this project. Places, people and
// stories in them are made up.
import { boats, bread, heron, reeds, valley } from './pictures.mjs';

const page = (kind, inside) => `<section class="page ${kind}">${inside}</section>`;
const paragraphs = (...texts) => texts.map((text) => `<p>${text}</p>`).join('');

export const english = {
  file: 'riverbank.pdf', language: 'en', direction: 'ltr', title: 'Riverbank',
  contents: [
    { title: 'Letter from the bank', page: 3 },
    { title: 'Stories', page: 4, items: [{ title: 'A week at walking speed', page: 4 }, { title: 'The heron keeps no diary', page: 8 }] },
    { title: 'Table', page: 7, items: [{ title: 'Ferry bread', page: 7 }] },
    { title: 'After dark: listening to reeds', page: 10 },
  ],
  pages: [
    page('cover', `${valley({ seed: 3 })}<header><b>Riverbank</b><span>Issue 1 · Sample</span></header><footer><h1>A week at walking speed</h1><p>Seven days beside one river, without a plan</p></footer>`),
    page('contents', `<h2>In this issue</h2><ol>
      <li><a href="#p3"><b>3</b><span>Letter from the bank</span></a></li><li><a href="#p4"><b>4</b><span>A week at walking speed<small>Seven days, one river, two shoes</small></span></a></li>
      <li><a href="#p7"><b>7</b><span>Ferry bread<small>Four things and some patience</small></span></a></li><li><a href="#p8"><b>8</b><span>The heron keeps no diary<small>On waiting well</small></span></a></li>
      <li><a href="#p10"><b>10</b><span>After dark<small>Listening to reeds</small></span></a></li></ol><div class="strip">${boats({ seed: 4 })}</div>`),
    page('letter', `<h2>Letter from the bank</h2>${paragraphs('Dear reader,', 'this is a small magazine about slow things. It has no news in it. A river gives the same answer to every hurry: it bends, and arrives anyway.', 'We asked a walker, a baker and a patient bird for their stories. None of them exists. The river does not exist either, but we hope that you will know it when you see it.', 'Turn the pages with your finger, the mouse or the arrow keys. Look for a word. Choose a sentence that you like, and send it to somebody.')}<p class="sign">The editors</p>`),
    page('picture', valley({ seed: 12, sky: ['#7fb0ad', '#f3e3c3'], sun: '#fffaf0', horizon: 0.36 })),
    page('story', `<p class="kicker">Stories</p><h2>A week at walking speed</h2><p class="lead">On the first morning I counted my steps. On the third I had forgotten why.</p><p class="by">By Ida Marsh</p><div class="text">${paragraphs(
      'The path begins behind the old pump house, where nobody has pumped anything for forty years. It is as wide as one person and as long as you like. I had seven days, a coat and a map that ended too early.',
      'A river looks busy from a train. From its bank it looks like somebody thinking. Every few minutes it changes its mind, and a stick that was going to the sea turns back to look at a stone.',
      'By noon I had met two dogs and one fisherman. The fisherman had caught nothing and was very content. “If I wanted fish,” he said, “I would go to a shop.”')}</div>`),
    page('story more', `<div class="text">${paragraphs(
      'On the second day it rained. I had been afraid of rain, and then I was in it, and it was only water. The fields smelled of iron and mint. A woman on a tractor offered me a lift, and was not offended when I said no.',
      'Walking speed is about four kilometres in an hour. At this speed you can read every sign, answer every greeting and still arrive before the evening. At this speed a hill is an event.',
      'On the fourth day the path went away from the water, over a ridge. I was surprised how quiet it was without the river, and how much I hurried to get back to it.')}</div><blockquote>From a train, a river looks busy. From its bank, it looks like somebody thinking.</blockquote><div class="text">${paragraphs('The last day was the shortest. I sat down where the river meets a larger one, and could not tell which water was mine. Then I went home by train, and looked out of the window all the way.')}</div>`),
    page('recipe', `<div class="strip">${bread({})}</div><p class="kicker">Table</p><h2>Ferry bread</h2><p class="lead">It rises while the ferry crosses, and bakes while it comes back.</p><div class="two"><ul><li>500 g flour</li><li>330 g lukewarm water</li><li>10 g salt</li><li>5 g dry yeast</li></ul><ol><li>Mix everything, and leave it alone for an hour.</li><li>Fold it four times, like a letter.</li><li>Wait another hour. Heat the oven to 230&nbsp;°C.</li><li>Cut the top, and bake it for 35 minutes.</li></ol></div>`),
    page('picture', heron({})),
    page('story', `<p class="kicker">Stories</p><h2>The heron keeps no diary</h2><p class="lead">It stands. That is most of the story.</p><p class="by">By Tom Alder</p><div class="text">${paragraphs(
      'I went to watch a heron for one morning, to learn how waiting is done. The heron was there before me. I think it is always there before you.',
      'For the first hour it did nothing, and did it very well. Its neck was folded like a question that has been put away for later. I moved four times. It did not move, and still knew everything.',
      'In the second hour a fish came. There was no hurry even then. There was a place where the heron was, and a place where the fish was, and suddenly they were the same place.',
      'I had written three pages. The heron shook one foot, went two steps on, and began again.')}</div>`),
    page('picture', reeds({})),
    page('story night', `<p class="kicker">After dark</p><h2>Listening to reeds</h2><p class="by">By Nour Hale</p><div class="text">${paragraphs(
      'Close your eyes beside a reed bed and it becomes a crowd. Somebody whispers, somebody hushes them, and then the whole theatre waits for the wind to say its line.',
      'There is no wind at midnight, and still they talk. They dry, they cool, they lean on one another. A coot turns in its sleep and all of them know it.',
      'Take no lamp. After ten minutes you will see the water, because the sky lies in it. After twenty you will hear the frogs, who have been silent only because of you.')}</div>`),
    page('back', `${boats({ seed: 21, width: 800, height: 1040, sky: '#e8604c', water: '#2c5f61', sails: ['#f3e3c3', '#e0a458', '#fffaf0'] })}<footer><b>Riverbank</b><p>A sample made for Laravel PDF Flipbook. Its words and drawings may be used freely, under the MIT licence.</p></footer>`),
  ],
};

export const arabic = {
  file: 'difaf.pdf', language: 'ar', direction: 'rtl', title: 'ضفاف',
  contents: [{ title: 'كلمة العدد', page: 3 }, { title: 'رحلة على مهل', page: 5 }, { title: 'خبز المعدّية', page: 6 }, { title: 'مالك الحزين لا يكتب', page: 7 }],
  pages: [
    page('cover', `${valley({ seed: 8, sky: ['#e8604c', '#f6c78b'], sun: '#fffaf0', river: '#f6c78b' })}<header><b>ضفاف</b><span>العدد الأول · نموذج</span></header><footer><h1>رحلة على مهل</h1><p>سبعة أيام بجوار نهر واحد، دون خطة</p></footer>`),
    page('contents', `<h2>في هذا العدد</h2><ol><li><a href="#p3"><b>٣</b><span>كلمة العدد</span></a></li><li><a href="#p5"><b>٥</b><span>رحلة على مهل<small>سبعة أيام ونهر واحد</small></span></a></li><li><a href="#p6"><b>٦</b><span>خبز المعدّية<small>أربعة مكونات وشيء من الصبر</small></span></a></li><li><a href="#p7"><b>٧</b><span>مالك الحزين لا يكتب<small>عن فن الانتظار</small></span></a></li></ol><div class="strip">${boats({ seed: 6 })}</div>`),
    page('letter', `<h2>كلمة العدد</h2>${paragraphs('عزيزي القارئ،', 'هذه مجلة صغيرة عن الأشياء البطيئة. لا أخبار فيها. للنهر جواب واحد عن كل استعجال: ينحني، ثم يصل على أي حال.', 'سألنا ماشيًا وخبازًا وطائرًا صبورًا عن حكاياتهم. لا وجود لأي منهم، ولا وجود للنهر أيضًا، لكننا نرجو أن تعرفه حين تراه.', 'اقلب الصفحات بإصبعك أو بالفأرة أو بمفاتيح الأسهم. ابحث عن كلمة، واختر جملة تعجبك وأرسلها إلى من تحب.')}<p class="sign">أسرة التحرير</p>`),
    page('picture', heron({ ground: '#f6c78b' })),
    page('story', `<p class="kicker">حكايات</p><h2>رحلة على مهل</h2><p class="lead">في الصباح الأول عددت خطواتي، وفي الثالث نسيت السبب.</p><p class="by">سلمى النجار</p><div class="text">${paragraphs('يبدأ الطريق خلف محطة المياه القديمة. عرضه يكفي شخصًا واحدًا، وطوله كما تشاء. كان معي سبعة أيام ومعطف وخريطة تنتهي قبل الأوان.', 'يبدو النهر مشغولًا من نافذة القطار، أما من ضفته فيبدو كمن يفكر. كل بضع دقائق يغير رأيه، فتعود عصا كانت ذاهبة إلى البحر لتنظر إلى حجر.', 'عند الظهر قابلت صيادًا لم يصطد شيئًا، وكان سعيدًا جدًا. قال: لو أردت السمك لذهبت إلى السوق.')}</div>`),
    page('recipe', `<div class="strip">${bread({ table: '#7da08e' })}</div><p class="kicker">المائدة</p><h2>خبز المعدّية</h2><p class="lead">يختمر في الذهاب، وينضج في الإياب.</p><div class="two"><ul><li>٥٠٠ جرام دقيق</li><li>٣٣٠ جرام ماء دافئ</li><li>١٠ جرامات ملح</li><li>٥ جرامات خميرة</li></ul><ol><li>اخلط المكونات واتركها ساعة.</li><li>اطوِ العجين أربع مرات كأنه رسالة.</li><li>انتظر ساعة أخرى، وسخّن الفرن.</li><li>اخبزه خمسًا وثلاثين دقيقة.</li></ol></div>`),
    page('story night', `<p class="kicker">حكايات</p><h2>مالك الحزين لا يكتب</h2><p class="lead">يقف. هذه معظم الحكاية.</p><p class="by">كريم فؤاد</p><div class="text">${paragraphs('ذهبت لأراقب مالك الحزين صباحًا كاملًا كي أتعلم الانتظار. كان هناك قبلي، وأظنه دائمًا هناك قبلك.', 'في الساعة الأولى لم يفعل شيئًا، وأتقن ذلك تمامًا. تحركتُ أربع مرات، ولم يتحرك هو، وكان يعرف كل شيء.', 'في الساعة الثانية جاءت سمكة. حتى عندها لم يستعجل.')}</div>`),
    page('back', `${boats({ seed: 31, width: 800, height: 1040, sky: '#7da08e', water: '#2c5f61', sails: ['#e8604c', '#fffaf0', '#e0a458'] })}<footer><b>ضفاف</b><p>نموذج أُعدّ لمشروع Laravel PDF Flipbook. يمكن استخدام نصوصه ورسومه بحرية وفق رخصة MIT.</p></footer>`),
  ],
};

export const styles = `
@page { size: 200mm 260mm; margin: 0; }
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font: 400 11.5pt/1.62 'Source Serif 4', serif; color: #1d2b2c; -webkit-print-color-adjust: exact; }
[lang=ar] body { font: 400 13.5pt/1.85 Amiri, serif; } [lang=ar] ol { list-style: arabic-indic; }
.page { position: relative; width: 200mm; height: 260mm; padding: 20mm 18mm 22mm; overflow: hidden; break-after: page; background: #fffaf0; }
.page::after { content: attr(data-number); position: absolute; bottom: 10mm; inset-inline-end: 18mm; font-size: 9pt; color: #5b6b69; }
.cover::after, .picture::after, .back::after { content: none; }
h1, h2, .cover b, .back b { font-family: Fraunces, serif; font-weight: 600; line-height: 1.08; letter-spacing: -.01em; }
[lang=ar] :is(h1, h2, .cover b, .back b) { font-family: Cairo, sans-serif; line-height: 1.35; letter-spacing: 0; }
.page > svg { position: absolute; inset: 0; width: 100%; height: 100%; }
.cover, .back { color: #fffaf0; }
.cover header { position: absolute; inset: 14mm 16mm auto; display: flex; justify-content: space-between; align-items: baseline; color: #173f45; }
.cover header b { font-size: 50pt; } .cover header span { font-size: 10pt; }
.cover footer { position: absolute; inset: auto 16mm 16mm; } .cover h1 { font-size: 38pt; max-width: 130mm; } .cover p { margin-top: 4mm; font-size: 13pt; }
.contents h2, .letter h2 { font-size: 32pt; margin-bottom: 10mm; color: #173f45; }
.contents ol { list-style: none; } .contents a { display: flex; gap: 8mm; padding: 3.6mm 0; border-top: .3mm solid #c9d3cb; color: inherit; text-decoration: none; font-size: 14pt; }
.contents b { width: 12mm; font-size: 18pt; line-height: 1.2; color: #c2412e; } .contents small { display: block; font-size: 10pt; color: #5b6b69; }
.strip { position: relative; margin: 10mm -18mm 0; height: 92mm; } .strip svg { width: 100%; height: 100%; }
.contents .strip { position: absolute; inset: auto 0 0; margin: 0; height: 88mm; } .contents::after { color: #fffaf0; }
.letter { background: #e4ebe0; } .letter p { max-width: 130mm; margin-bottom: 5mm; font-size: 14pt; } .sign { font-style: italic; } [lang=ar] .sign { font-style: normal; }
.kicker { margin-bottom: 3mm; font-size: 10pt; font-weight: 600; color: #c2412e; } .story h2, .recipe h2 { font-size: 30pt; color: #173f45; margin-bottom: 5mm; }
.lead { font-size: 15pt; line-height: 1.45; margin-bottom: 4mm; } [lang=ar] .lead { font-size: 16pt; line-height: 1.7; } .by { margin-bottom: 8mm; font-size: 10pt; color: #5b6b69; }
.text { columns: 2; column-gap: 9mm; font-size: 14.5pt; } [lang=ar] .text { font-size: 17pt; } .text p + p { text-indent: 5mm; }
blockquote { margin: 10mm 0; padding: 7mm 0; border-block: .4mm solid #c2412e; font: 600 21pt/1.25 Fraunces, serif; color: #173f45; }
.recipe .strip { margin: -20mm -18mm 9mm; height: 100mm; } .two { display: grid; font-size: 13.5pt; grid-template-columns: 1fr 1.6fr; gap: 10mm; } .two :is(ul, ol) { padding-inline-start: 5mm; } .two li { margin-bottom: 2.5mm; }
.night { background: #12343b; color: #f3e3c3; } .night h2 { color: #fffaf0; } .night :is(.kicker, .by) { color: #e0a458; } .night::after { color: #f3e3c3; }
.back footer { position: absolute; inset: auto 16mm 16mm; } .back b { font-size: 30pt; } .back p { margin-top: 3mm; max-width: 110mm; font-size: 10.5pt; }
`;

export const document = ({ language, direction, title, pages }) => `<!doctype html><html lang="${language}" dir="${direction}"><meta charset="utf-8"><title>${title}</title><link rel="stylesheet" href="fonts.css"><style>${styles}</style><body>${
  pages.map((made, i) => made.replace('<section ', `<section id="p${i + 1}" data-number="${direction === 'rtl' ? (i + 1).toLocaleString('ar-EG') : i + 1}" `)).join('')}</body></html>`;
