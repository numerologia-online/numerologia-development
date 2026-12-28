// Owner-editor preview for the approved "Важные числа месяца" method.
// No LLM, no server request, no date invention; import the existing canonical pair table.
// Customer delivery is deliberately separate and has not been enabled.
import { getPersonalMonthLink } from "../personal-month-links.js?v=1";
const reduce9 = value => {
  let n = Math.abs(Math.trunc(Number(value) || 0));
  while (n > 9) n = String(n).split("").reduce((sum, digit) => sum + Number(digit), 0);
  return n || 9;
};
const reduce22 = value => {
  let n = Math.abs(Math.trunc(Number(value) || 0));
  while (n > 22) n -= 22;
  return n || 22;
};
const reduce31 = value => {
  let n = Math.abs(Math.trunc(Number(value) || 0));
  while (n > 31) n -= 31;
  return n || 31;
};
const digitSum = n => String(n).split("").reduce((total, digit) => total + Number(digit), 0);
const lifePathNumber = ({day, month, year}) => {
  let n = digitSum(day) + digitSum(month) + digitSum(year);
  while (n > 9 && n !== 11 && n !== 22 && n !== 33) n = digitSum(n);
  return n;
};
export function parseMagazineBirth(value) {
  const match = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(value.trim());
  if (!match) throw Error("Укажите дату рождения в формате ДД.ММ.ГГГГ.");
  const day = +match[1], month = +match[2], year = +match[3];
  const check = new Date(Date.UTC(year, month - 1, day));
  if (check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day || year < 1900 || year > 2026)
    throw Error("Проверьте дату рождения.");
  return {day, month, year};
}
// Same personal-day and position formula as personal-day-feature.js; do not reduce to the 1–9 cycle alone.
export function importantDatePair(birth, calendarDay, month = 1, year = 2027) {
  const py = reduce9(birth.day + birth.month + digitSum(year));
  const pm = reduce9(py + month);
  const pd = reduce9(pm + calendarDay);
  const universal = reduce9(calendarDay + month + digitSum(year));
  const energy = reduce22(pd + pm + universal + birth.day + month);
  const position = reduce31(lifePathNumber(birth) + birth.day + calendarDay + digitSum(birth.year));
  return {energy, position, personalYear: py, personalMonth: pm, personalDayNumber: pd};
}
const advice = {
  "Дни риска": ["День повышенной внимательности", "Оставьте запас времени, не принимайте важные решения в раздражении и внимательно проверяйте то, что подписываете или оплачиваете. Не нужно пугаться даты или отменять обычную жизнь, достаточно избегать неоправданного риска."],
  "Покупки и траты": ["Осторожнее с импульсивными покупками", "Прежде чем расплачиваться, сравните цены и ещё раз проверьте, нужна ли вам эта вещь. Особенно полезно отказаться от покупок ради чужого одобрения и от обещаний лёгкой выгоды."],
  "Конфликты и необдуманные действия": ["Берегите отношения от поспешности", "Если разговор начинает накаляться, не спешите ставить ультиматумы. Перенесите сложное обсуждение на спокойный момент, когда сможете ясно сказать о своих потребностях и выслушать другого человека."],
  "Обман, документы и решения на нервах": ["Проверяйте условия и обещания", "Важные документы, переводы денег и договорённости требуют второго внимательного прочтения. Не соглашайтесь под давлением времени и не стесняйтесь задавать уточняющие вопросы."],
  "Риск физического перегруза": ["Поберегите свои силы", "Распределите нагрузку и запланируйте паузы. Не превращайте обычные дела в проверку выносливости, оставьте место для сна, еды и спокойного восстановления. Это рекомендация о режиме, не медицинский прогноз."],
  "Для денег и покупок": ["День для продуманных финансовых дел", "Хороший повод сравнить варианты покупки, обсудить условия работы или навести порядок в бюджете. Используйте возможность осознанно и проверяйте реальные цифры, даже если предложение кажется привлекательным."],
  "Для разговоров и признаний": ["День для тёплого разговора", "Попробуйте сказать важное простыми словами, поблагодарить близкого человека, обсудить планы или предложить встречу. Искренность особенно полезна, когда в ней остаётся место для ответа другого."],
  "Для смелых действий": ["День первого шага", "Выберите одно дело, которое давно откладывали из-за сомнений. Покажите работу, отправьте предложение или начните обучение с небольшого практического шага, не требуя от себя идеального результата."],
  "Для тишины и предчувствия": ["День для тишины и восстановления", "Устройте себе спокойный час без чужих советов и информационного шума. Можно погулять, записать мысли или просто отдохнуть. Не торопитесь с выводами, если пока не хватает фактов."],
  "Рука Бога. Это событие для тебя.": ["Заметьте необычную возможность", "Обратите внимание на неожиданное приглашение, подсказку или полезное знакомство. Не считайте совпадение гарантией успеха, но исследуйте возможность и сделайте небольшой разумный шаг."],
  "Счастливое совпадение. Заметь его.": ["Шанс, который легко пропустить", "Оставьте немного места для спонтанности. Интересный разговор, новая идея или маленькое изменение планов могут подсказать удачное направление, если вы заметите их и проверите на практике."],
  "Скажи ДА": ["День открытости новым возможностям", "Если появляется интересное предложение, не отвергайте его автоматически из осторожности. Узнайте подробности, оцените условия и разрешите себе попробовать то, что действительно вам подходит."],
  "День обновления и новых начинаний": ["Обновление и новое начало", "Уделите внимание себе и переменам, к которым давно готовы. В существующем календаре этот день отмечен также как подходящий для стрижки и смены образа."],
  "День избавления от лишнего": ["Завершение и освобождение пространства", "Наведите порядок, закончите старое дело и уберите из дома ненужное. Не торопитесь начинать новое, если можно спокойно закрыть то, что уже давно требует внимания."]
};
export function buildImportantDates(birth, month = 1, year = 2027) {
  if (month < 1 || month > 12 || year < 2000 || year > 2100) throw Error("Неверный месяц.");
  const total = new Date(year, month, 0).getDate();
  const events = [];
  for (let day = 1; day <= total; day++) {
    const pair = importantDatePair(birth, day, month, year);
    const match = getPersonalMonthLink(pair.energy, pair.position);
    if (match) {
      const editorial = advice[match.group];
      if (!editorial) throw Error("Нет описания для утверждённой категории: " + match.group);
      events.push({date: String(day).padStart(2, "0")+"."+String(month).padStart(2, "0")+"."+year,
        day, status: match.status, category: match.group, title: editorial[0], description: editorial[1]});
    }
    // The existing realMonthCalendar also displays two additional personal-day groups.
    // These can coincide with a linked day and MUST not replace its category.
    const extra = pair.personalDayNumber === 1 ? "День обновления и новых начинаний"
      : pair.personalDayNumber === 9 ? "День избавления от лишнего" : null;
    if (extra) {
      const editorial = advice[extra];
      events.push({date: String(day).padStart(2, "0")+"."+String(month).padStart(2, "0")+"."+year,
        day, status: "good", category: extra, title: editorial[0], description: editorial[1]});
    }
  }
  return {personalYear: reduce9(birth.day+birth.month+digitSum(year)),
    personalMonth: reduce9(reduce9(birth.day+birth.month+digitSum(year))+month),events};
}
