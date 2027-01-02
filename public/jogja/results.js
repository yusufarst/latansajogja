'use strict';
// BR-72, BR-83, BR-102. Only display the scoped ledger values supplied by Laravel.
const Results=(()=>{
 const J=AppData.project;
 const allocation=p=>J.canScope(p.scope)?boot.state.reports.projects?.[p.serverId]||null:null;
 const cohort=p=>allocation(p)?.date||p.orderRecordedAt||p.createdAt||p.date;
 const of=p=>{
  const v=allocation(p);
  return v?.revenue==null?null:{p,...v}
 };
 const pct=x=>x==null?'–':fmt(x)+'%';
 return {cohort,of,allocation,pct}
})();
