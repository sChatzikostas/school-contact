const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
class Element {
  constructor() { this.handlers = {}; this.children = []; this.dataset = {}; this.classList = { add() {}, remove() {}, toggle() {} }; this.value = ''; this.hidden = false; }
  addEventListener(type, fn) { (this.handlers[type] ||= []).push(fn); }
  fire(type, target = this) { const e = { target, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } }; for (const fn of this.handlers[type] || []) fn(e); return e; }
  append(...items) { for (const item of items) { item.parentNode = this; this.children.push(item); } }
  remove() { this.parentNode.children = this.parentNode.children.filter(x => x !== this); }
  querySelector() { return null; }
  querySelectorAll(s) { return s === 'input[name="staff_ids[]"]' ? this.children.filter(x => x.name === 'staff_ids[]') : []; }
  setAttribute() {}
  closest() { return null; }
  matches() { return false; }
  focus() {}
}
const el = () => new Element();
const search = el(), category = el(), availability = el(), filtersForm = el(), all = el(), summary = el(), count = el(), clear = el();
category.value = availability.value = 'all'; category.options = ['all','teachers','other'].map(value => ({value})); availability.options = ['all','available','unavailable'].map(value => ({value}));
const rows = [['1','teachers','anna',true],['2','other','bob',false],['3','teachers','cathy',true]].map(([id,cat,name,active]) => {
  const row=el(), input=el(); input.value=id; row.input=input; row.dataset={sc21StaffId:id,sc21Category:cat,sc21Search:name,sc21Active:active?'1':'0',sc21CanActivate:'1'};
  row.querySelector = s => s === '.sc21-staff-selection' ? input : s === '.is-available' && active ? {} : null; return row;
});
const tbody=el(); tbody.querySelectorAll=()=>rows; tbody.querySelector=()=>null;
const table=el(); table.tBodies=[tbody]; table.querySelector=s=>s==='#sc21-select-all-staff'?all:null;
const toggle1=el(), toggle2=el(), exportForm=el(), deleteForm=el(), deleteButton=el(), dialog=el(), message=el(), confirm=el(); dialog.showModal=()=>{dialog.open=true}; dialog.close=()=>{dialog.open=false};
summary.querySelector=s=>s==='.sc21-selected-count'?count:null;
const map={'.sc21-staff-table':table,'#sc21-search':search,'.sc21-staff-filters':filtersForm,'#sc21-category-filter':category,'#sc21-availability':availability,'.sc21-clear-filters':clear,'.sc21-selection-summary':summary,'#sc21-bulk-activate':el(),'#sc21-bulk-deactivate':el(),'#sc21-bulk-export':el(),'#sc21-bulk-export-form':exportForm,'#sc21-bulk-delete':deleteButton,'#sc21-bulk-delete-form':deleteForm,'#sc21-bulk-delete-dialog':dialog,'#sc21-bulk-delete-message':message,'#sc21-bulk-delete-confirm':confirm};
let live; filtersForm.append = x => { live=x; };
const sortLink=el(); sortLink.href='http://localhost/wp-admin/admin.php?page=sc21-school-communication&sc21_orderby=name'; sortLink.matches=s=>s==='.sc21-sort-link';
const document={documentElement:el(),querySelector:s=>map[s]||null,querySelectorAll:s=>s==='.sc21-bulk-toggle-form'?[toggle1,toggle2]:s.startsWith('.sc21-sort-link,')?[sortLink]:[],createElement:()=>el(),addEventListener(){}};
const location=new URL('http://localhost/wp-admin/admin.php?page=sc21-school-communication'); const window={location,addEventListener(){},history:{replaceState(){}}};
let timers = new Map(), next=0; const context={document,window,URL,setTimeout:fn=>{timers.set(++next,fn); return next},clearTimeout:id=>timers.delete(id)};
vm.runInNewContext(fs.readFileSync('school-contact/assets/admin.js','utf8'),context);
const select = (...ids) => { for(const row of rows) { row.input.checked=ids.includes(row.input.value); row.input.fire('change'); } };
const ids = form => form.children.filter(x=>x.name==='staff_ids[]').map(x=>x.value);
for (const form of [toggle1,toggle2,exportForm,deleteForm]) { select('1','3'); assert.equal(form.fire('submit').defaultPrevented,false); assert.deepEqual(ids(form),['1','3']); }
select('1','2'); deleteButton.fire('click'); assert.match(message.textContent,/2/); assert.equal(dialog.open,true);
category.value='teachers'; category.fire('change'); assert.equal(rows[0].input.checked,false); assert.equal(rows[1].input.checked,false);
select('1'); category.fire('change'); assert.equal(rows[0].input.checked,true);
search.value='bob'; search.fire('input'); assert.equal(exportForm.fire('submit').defaultPrevented,true); assert.equal(rows[0].input.checked,false); assert.equal(rows[1].hidden,true);
category.value='all'; category.fire('change'); all.checked=true; all.fire('change'); assert.equal(rows[1].input.checked,true); assert.equal(rows[0].input.checked,false);
search.value=''; search.fire('input'); deleteButton.fire('click'); assert.equal(rows[1].input.checked,false);
select('1'); clear.fire('click'); assert.equal(rows[0].input.checked,true);
const availableButton=el(); availableButton.dataset.filter='available'; availableButton.closest=()=>availableButton;
select('1'); live.fire('click',availableButton); assert.equal(rows[0].input.checked,false); assert.equal(rows[1].hidden,true);
select('1'); live.fire('click',availableButton); assert.equal(rows[0].input.checked,true);
for (const form of [toggle1,toggle2,exportForm,deleteForm]) {
  search.value=''; search.fire('input'); form.fire('submit'); select('1');
  search.value='cathy'; search.fire('input'); assert.equal(form.fire('submit').defaultPrevented,true);
  assert.equal(rows[0].input.checked,false);
}
search.value=''; search.fire('input'); category.value='all'; category.fire('change');
select('1'); sortLink.fire('click'); assert.equal(rows[0].input.checked,true, 'sorting preserves selection');
category.value='teachers'; category.fire('change'); select('1'); clear.fire('click'); assert.equal(rows[0].input.checked,false, 'effective reset clears selection');
select('1'); dialog.close(); search.value='bob'; search.fire('input'); deleteButton.fire('click'); assert.equal(dialog.open,false, 'pending search prevents stale delete dialog'); assert.equal(rows[0].input.checked,false);
console.log('SC-001 synthetic selection assertions passed');
