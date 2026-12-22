const intro = require('./intro.js');
const parts = [...require('./content_public.js'), ...require('./content_facility1.js'), ...require('./content_facility2.js'), ...require('./content_facility3.js'), ...require('./content_client_admin.js')];
// number parts sequentially, resolve screenshots
const fs = require('fs'), path = require('path');
const res = {};
for (const run of ['run1', 'run2', 'run3', 'run4', 'run5', 'run6']) { try { const r = JSON.parse(fs.readFileSync(path.join(__dirname, run, 'results.json'), 'utf8')); for (const [k, v] of Object.entries(r)) if (v.status === 200 && v.file && !(v.text || '').startsWith('{"')) res[k] = run + '/shots/' + v.file; } catch (e) {} }
const pref = { d_project: 44, c_boq: 44, c_certificates: 44, c_variations: 44, c_subcontracts: 44, c_schedule: 44, c_advance: 44, c_costs: 44, c_claims: 44, s_daily: 44, s_equipment: 44, s_petty: 44, s_hse: 44, f_hr_employees: 44, f_hr_attendance: 44, f_accounting_periods: 44, f_reconciliations: 44, ...(intro.prefer || {}) };
res['c_boq__u44'] = 'run3/shots/c_boq__u44.jpg';
const missing = [];
const ord = ['الأول','الثاني','الثالث','الرابع','الخامس','السادس','السابع','الثامن','التاسع','العاشر','الحادي عشر','الثاني عشر','الثالث عشر','الرابع عشر','الخامس عشر'];
parts.forEach((p, i) => { p.num = 'القسم ' + ord[i];
  p.sections = p.sections.filter(s => {
    const users = [pref[s.id], 8, 44, 3, 10, 'guest'].filter(Boolean);
    for (const u of users) { const f = res[s.id + '__u' + u]; if (f) { s.shot = f; return true; } }
    missing.push(s.id); return false; }); });
if (missing.length) console.log('missing shots:', missing.join(','));
module.exports = { ...intro, parts };
