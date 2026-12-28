// Monthly-magazine significant dates, version 3. Editorial proposal, not customer-facing.
// Reuses the existing 1–9 personal year / month / day and universal day arithmetic.
// Unlike the existing DOB-specific 1–22 personal day calendar, these dates
// intentionally depend only on the personal year + calendar month, as requested.
// No arbitrary spreading, no enforced number of dates, no prose reused by Gemini.
const digitSum = n => String(n).split("").reduce((sum,d)=>sum+Number(d),0);
export const reduce9 = n => {
  n=Math.abs(Math.trunc(Number(n)||0));
  while(n>9)n=digitSum(n);
  return n || 9;
};
export const significantDateRules = Object.freeze([
  {id:"financial_risk", status:"risk", title:"Деньги и необдуманные траты", personalDays:[8,4], universalDays:[5,9], theme:"деньги", guidance:"Риск импульсивных решений, ненужных обязательств и трат ради впечатления. Раскрыть, что опасно именно для этой связки месяца."},
  {id:"conflict_risk", status:"risk", title:"Осторожнее со словами и конфликтами", personalDays:[5,9], universalDays:[1,7], theme:"отношения", guidance:"Не провоцировать разрыв, не говорить обидное на эмоциях, помнить о личных границах."},
  {id:"documents_risk", status:"risk", title:"Документы и важные решения", personalDays:[4,8], universalDays:[3,5], theme:"решения", guidance:"Перепроверить юридические и финансовые условия, избегать спешки."},
  {id:"overload_risk", status:"risk", title:"Берегите силы", personalDays:[7,9], universalDays:[5,8], theme:"ресурс", guidance:"Не переутомляться, делегировать, предусмотреть время на отдых; не ставить диагнозы."},
  {id:"financial_chance", status:"chance", title:"Возможности для денег и дела", personalDays:[8,1], universalDays:[1,8], theme:"деньги", guidance:"Разумные переговоры, предложение сотрудничества, начало подготовленного дела без обещания гарантированного дохода."},
  {id:"heart_to_heart", status:"good", title:"Дни душевных разговоров", personalDays:[2,6], universalDays:[2,3,6], theme:"отношения", guidance:"Обсуждение чувств, честные договорённости, восстановление близости и уважение границ."},
  {id:"initiative", status:"chance", title:"Время действовать", personalDays:[1,3], universalDays:[1,5,8], theme:"дело", guidance:"Сделать конкретный первый шаг, не откладывать важную инициативу и оценивать реальные условия."},
  {id:"celebrate", status:"good", title:"Когда порадовать себя", personalDays:[3,6], universalDays:[3,6], theme:"радость", guidance:"Творчество, свидания, маленькие удовольствия без чувства вины и ненужных расходов."},
  {id:"rest", status:"good", title:"Дни для отдыха и восстановления", personalDays:[7,2], universalDays:[2,7], theme:"ресурс", guidance:"Оставить время для тишины, отдыха, восстановления сна и личного пространства."},
  {id:"love", status:"good", title:"Любовь и близкие люди", personalDays:[6,2], universalDays:[2,6], theme:"отношения", guidance:"Домашнее тепло, искренность, благодарность близким; учитывать положение одинокой женщины."},
  {id:"serendipity", status:"chance", title:"Не упустите необычную возможность", personalDays:[3,5], universalDays:[1,5], theme:"шанс", guidance:"Внимательно рассмотреть новое предложение или знакомство, не обещая чудес и не игнорируя проверку фактов."},
]);
const priority={risk:0,chance:1,good:2};
// Themes vary with the personal month. Every selected date must first satisfy
// a real day-pair rule. We curate groups, never manufacture or move dates.
export const personalMonthThemes=Object.freeze({
  1:["дело","шанс","решения","деньги"],
  2:["отношения","ресурс","радость","деньги"],
  3:["радость","шанс","дело","отношения"],
  4:["решения","деньги","ресурс","дело"],
  5:["шанс","дело","отношения","деньги"],
  6:["отношения","радость","ресурс","деньги"],
  7:["ресурс","решения","отношения","шанс"],
  8:["деньги","дело","решения","ресурс"],
  9:["ресурс","отношения","решения","шанс"]
});
export function buildCommonDates(personalYear,calendarMonth=1,calendarYear=2027){
  const py=Number(personalYear),month=Number(calendarMonth),year=Number(calendarYear);
  if(!Number.isInteger(py)||py<1||py>9||!Number.isInteger(month)||month<1||month>12||!Number.isInteger(year)||year!==2027)
    throw Error("MONTHLY_MAGAZINE_PERIOD_INVALID");
  const pm=reduce9(py+month);
  const count=new Date(Date.UTC(year,month,0)).getUTCDate();
  const matches=[];
  for(let day=1;day<=count;day++){
    const personalDay=reduce9(pm+day);
    const universalDay=reduce9(day+month+digitSum(year));
    const applicable=significantDateRules.filter(r=>r.personalDays.includes(personalDay)&&r.universalDays.includes(universalDay));
    if(!applicable.length)continue;
    // Keep a single meaning per selected date. Priority is editorial, not random.
    applicable.sort((a,b)=>priority[a.status]-priority[b.status]||significantDateRules.indexOf(a)-significantDateRules.indexOf(b));
    const chosen=applicable[0];
    matches.push({day,date:String(day).padStart(2,"0")+"."+String(month).padStart(2,"0")+"."+year,
      ruleId:chosen.id,status:chosen.status,personalDay,universalDay});
  }
  const groups=significantDateRules.map(rule=>{
    const dates=matches.filter(m=>m.ruleId===rule.id);
    return dates.length?{id:rule.id,title:rule.title,status:rule.status,theme:rule.theme,
      dates:dates.map(d=>d.date),days:dates.map(d=>d.day),guidance:rule.guidance}:null;
  }).filter(Boolean);
  const themes=personalMonthThemes[pm];
  const ranked=[...groups].sort((a,b)=>{
    const ta=themes.indexOf(a.theme),tb=themes.indexOf(b.theme);
    const sa=ta<0?9:ta,sb=tb<0?9:tb;
    return sa-sb||priority[a.status]-priority[b.status]||significantDateRules.findIndex(r=>r.id===a.id)-significantDateRules.findIndex(r=>r.id===b.id);
  });
  const featured=[];
  let total=0;
  for(const g of ranked){
    if(featured.length>=3)break;
    if(total+g.days.length>12)continue;
    featured.push(g);total+=g.days.length;
  }
  const featuredIds=new Set(featured.map(g=>g.id));
  const significant=matches.filter(m=>featuredIds.has(m.ruleId));
  return {method:"monthly-magazine-significant-v3",status:"editorial_draft",calendarYear:year,calendarMonth:month,
    personalYear:py,personalMonth:pm,totalMarkedDays:significant.length,groups:featured,dates:significant};
}
