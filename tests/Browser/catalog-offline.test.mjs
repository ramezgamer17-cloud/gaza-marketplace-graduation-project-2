import { strict as assert } from 'node:assert'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { runInNewContext } from 'node:vm'

const source = path => readFileSync(new URL('../../'+path,import.meta.url),'utf8')
const origin = 'https://market.example'
test('offline fallback only handles public navigation, never account, chat or writes',async()=>{
    const events = {}
    runInNewContext(source('public/order-push-sw.js'), {
        self:{location:{origin},addEventListener:(name,fn)=>events[name]=fn},
        URL, fetch:async()=>{throw Error('offline')}, caches:{match:async key=>key},
    })
    function navigate(path,method='GET'){
        let result
        events.fetch({request:{url:origin+path,mode:'navigate',method},respondWith:p=>result=p})
        return result
    }
    for(const path of ['/','/stores','/store/abc']) assert.equal(await navigate(path),'/offline.html')
    for(const path of ['/checkout','/account','/chat','/cart','/vendor','/store/a/manage']) assert.equal(navigate(path),undefined)
    assert.equal(navigate('/store/a','POST'),undefined)
})
test('snapshot contains public catalog fields only and remembers scroll',()=>{
    let saved
    const card={dataset:{name:'item',price:'22',addUrl:'private',authed:'signed',token:'sensitive'},querySelector:()=>null}
    runInNewContext(source('resources/js/offline.js'),{
        window:{scrollY:245},navigator:{}, location:{pathname:'/',search:''},addEventListener(){},
        document:{title:'market',querySelectorAll:s=>s.includes('data-product')?[card]:[]},
        localStorage:{getItem:()=>null,setItem:(key,value)=>saved=value}
    })
    assert.equal(JSON.parse(saved)[0].y,245)
    assert.deepEqual(JSON.parse(saved)[0].products,[{name:'item',price:'22'}])
    new Function(source('public/offline.html').split('<script>')[1].split('</script>')[0])
})
test('story navigation crosses shops and pauses while choosing',()=>{
    const script=source('resources/views/home.blade.php').split('groups: @js($storyGroups->values()),')[1].split('}">')[0]
    const model=runInNewContext('({'+script+'})',{document:{body:{style:{}}},navigator:{},Image:class{},setInterval:()=>1,clearInterval(){}})
    model.groups=[1,2].map(id=>({stories:[{id,viewed:true,media_type:'image'}]}))
    model.$refs={}
    model.openGroup(0)
    model.next()
    assert.equal(model.groupIndex,1)
    model.togglePicker()
    assert.equal(model.timer,null)
    model.prev()
    assert.equal(model.groupIndex,1)
    model.togglePicker()
    model.prev()
    assert.equal(model.groupIndex,0)
})
