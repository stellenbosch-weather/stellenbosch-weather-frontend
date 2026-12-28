const assert = require('node:assert/strict');
const {stationRows,displayMonth} = require('../../../public/rainfall/rainfall.js');
const archive = require('../../../public/rainfall/legacy.json');
const lcao = stationRows(2026,'lcao',{
    '2026-10':{value:37.6}, '2026-11':{value:5.6}, '2026-12':{value:3.1,provisional:true}
},'2026-12');
const sb = stationRows(2026,'sb',{
    '2026-09':{value:99,complete:true}, '2026-10':{value:28,complete:false},
    '2026-11':{value:0,complete:true}, '2026-12':{value:2.8,complete:false}
},'2026-12');
assert.equal(sb[8].value,null);
const october = displayMonth({sb:sb[9],lcao:lcao[9]});
assert.equal(october.value,37.6);
assert.equal(october.source,'LCAO');
assert.deepEqual(sb[9],{value:28,complete:false});
assert.deepEqual(displayMonth({sb:sb[10],lcao:lcao[10]}),{value:0,source:'Sonbesie'});
assert.deepEqual(displayMonth({sb:sb[11],lcao:lcao[11]}),{value:2.8,source:'Sonbesie',partial:true});
assert.deepEqual(displayMonth({lcao:lcao[11]}),{value:3.1,source:'LCAO',partial:true});
const january = stationRows(2027,'sb',{'2027-01':{value:0},'2027-02':{value:1}},'2027-01');
assert.deepEqual(displayMonth({sb:january[0]}),{value:0,source:'Sonbesie',partial:true});
assert.equal(displayMonth({sb:january[1]}).value,null);
assert.equal(displayMonth({}).value,null);
const elsenburg = stationRows(2011,'elsenburg',archive.elsenburg,'2026-12')[5];
assert.deepEqual(displayMonth({elsenburg,lcao:{value:2,complete:false}}),{value:88.23,source:'Elsenburg'});
assert.equal(displayMonth({elsenburg,lcao:lcao[9]}).value,37.6);
assert.equal(displayMonth({elsenburg:{value:3,complete:false}}).value,null);
assert.equal(stationRows(2013,'elsenburg',archive.elsenburg,'2026-12')[8].complete,false);
assert.equal(stationRows(2024,'ee',{'2024-02':{value:2,coverage:41760}},'2026-12')[1].complete,true);
console.log('Monthly station precedence and partial chart readings passed.');

const ghcn = require('../../../public/rainfall/ghcn.json');
const first = stationRows(1878,'tnk',ghcn.tnk,'2026-12');
assert.deepEqual(first[9],{value:111.2,complete:true});
assert.equal(first[11].value,null);
const jan1903 = stationRows(1903,'elsenburg',ghcn.elsenburg,'2026-12')[0];
assert.deepEqual(jan1903,{value:193.8,complete:false});
assert.equal(displayMonth({elsenburg:jan1903}).value,null);
assert.equal(displayMonth({tnk:first[9],elsenburg:{value:1,complete:true}}).source,'Stellenbosch (TNK)');
assert.equal(stationRows(1954,'elsenburg',ghcn.elsenburg,'2026-12')[6].value,null);
assert.equal(stationRows(1954,'tnk',ghcn.tnk,'2026-12')[6].value,null);
