function n(t){return new Proxy({},{get:(o,e)=>typeof e=="symbol"||e==="then"?void 0:()=>Promise.reject(new Error(`${t} is not part of this edition of Siren.`))})}export{n as u};
