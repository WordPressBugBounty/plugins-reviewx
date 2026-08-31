var xn = Object.defineProperty;
var An = (r, t, e) => t in r ? xn(r, t, { enumerable: !0, configurable: !0, writable: !0, value: e }) : r[t] = e;
var p = (r, t, e) => (An(r, typeof t != "symbol" ? t + "" : t, e), e);
import { D as v, g as wn, a as P } from "./index-DdrMaACh.mjs";
import "vue";
var br = typeof global == "object" && global && global.Object === Object && global, Tn = typeof self == "object" && self && self.Object === Object && self, Y = br || Tn || Function("return this")(), at = Y.Symbol, yr = Object.prototype, qn = yr.hasOwnProperty, Ln = yr.toString, Mt = at ? at.toStringTag : void 0;
function Sn(r) {
  var t = qn.call(r, Mt), e = r[Mt];
  try {
    r[Mt] = void 0;
    var s = !0;
  } catch {
  }
  var n = Ln.call(r);
  return s && (t ? r[Mt] = e : delete r[Mt]), n;
}
var Cn = Object.prototype, On = Cn.toString;
function kn(r) {
  return On.call(r);
}
var In = "[object Null]", Rn = "[object Undefined]", xs = at ? at.toStringTag : void 0;
function _t(r) {
  return r == null ? r === void 0 ? Rn : In : xs && xs in Object(r) ? Sn(r) : kn(r);
}
function Q(r) {
  return r != null && typeof r == "object";
}
var ht = Array.isArray;
function ct(r) {
  var t = typeof r;
  return r != null && (t == "object" || t == "function");
}
function vr(r) {
  return r;
}
var Bn = "[object AsyncFunction]", _n = "[object Function]", Mn = "[object GeneratorFunction]", Dn = "[object Proxy]";
function rs(r) {
  if (!ct(r))
    return !1;
  var t = _t(r);
  return t == _n || t == Mn || t == Bn || t == Dn;
}
var xe = Y["__core-js_shared__"], As = function() {
  var r = /[^.]+$/.exec(xe && xe.keys && xe.keys.IE_PROTO || "");
  return r ? "Symbol(src)_1." + r : "";
}();
function $n(r) {
  return !!As && As in r;
}
var Pn = Function.prototype, Un = Pn.toString;
function gt(r) {
  if (r != null) {
    try {
      return Un.call(r);
    } catch {
    }
    try {
      return r + "";
    } catch {
    }
  }
  return "";
}
var jn = /[\\^$.*+?()[\]{}|]/g, Fn = /^\[object .+?Constructor\]$/, Hn = Function.prototype, zn = Object.prototype, Vn = Hn.toString, Kn = zn.hasOwnProperty, Gn = RegExp(
  "^" + Vn.call(Kn).replace(jn, "\\$&").replace(/hasOwnProperty|(function).*?(?=\\\()| for .+?(?=\\\])/g, "$1.*?") + "$"
);
function Zn(r) {
  if (!ct(r) || $n(r))
    return !1;
  var t = rs(r) ? Gn : Fn;
  return t.test(gt(r));
}
function Wn(r, t) {
  return r == null ? void 0 : r[t];
}
function pt(r, t) {
  var e = Wn(r, t);
  return Zn(e) ? e : void 0;
}
var Be = pt(Y, "WeakMap"), ws = Object.create, Xn = /* @__PURE__ */ function() {
  function r() {
  }
  return function(t) {
    if (!ct(t))
      return {};
    if (ws)
      return ws(t);
    r.prototype = t;
    var e = new r();
    return r.prototype = void 0, e;
  };
}();
function Yn(r, t, e) {
  switch (e.length) {
    case 0:
      return r.call(t);
    case 1:
      return r.call(t, e[0]);
    case 2:
      return r.call(t, e[0], e[1]);
    case 3:
      return r.call(t, e[0], e[1], e[2]);
  }
  return r.apply(t, e);
}
function Jn(r, t) {
  var e = -1, s = r.length;
  for (t || (t = Array(s)); ++e < s; )
    t[e] = r[e];
  return t;
}
var Qn = 800, ti = 16, ei = Date.now;
function si(r) {
  var t = 0, e = 0;
  return function() {
    var s = ei(), n = ti - (s - e);
    if (e = s, n > 0) {
      if (++t >= Qn)
        return arguments[0];
    } else
      t = 0;
    return r.apply(void 0, arguments);
  };
}
function ri(r) {
  return function() {
    return r;
  };
}
var ue = function() {
  try {
    var r = pt(Object, "defineProperty");
    return r({}, "", {}), r;
  } catch {
  }
}(), ni = ue ? function(r, t) {
  return ue(r, "toString", {
    configurable: !0,
    enumerable: !1,
    value: ri(t),
    writable: !0
  });
} : vr, ii = si(ni);
function li(r, t) {
  for (var e = -1, s = r == null ? 0 : r.length; ++e < s && t(r[e], e, r) !== !1; )
    ;
  return r;
}
var oi = 9007199254740991, ai = /^(?:0|[1-9]\d*)$/;
function Nr(r, t) {
  var e = typeof r;
  return t = t ?? oi, !!t && (e == "number" || e != "symbol" && ai.test(r)) && r > -1 && r % 1 == 0 && r < t;
}
function ns(r, t, e) {
  t == "__proto__" && ue ? ue(r, t, {
    configurable: !0,
    enumerable: !0,
    value: e,
    writable: !0
  }) : r[t] = e;
}
function Xt(r, t) {
  return r === t || r !== r && t !== t;
}
var ci = Object.prototype, ui = ci.hasOwnProperty;
function Er(r, t, e) {
  var s = r[t];
  (!(ui.call(r, t) && Xt(s, e)) || e === void 0 && !(t in r)) && ns(r, t, e);
}
function hi(r, t, e, s) {
  var n = !e;
  e || (e = {});
  for (var i = -1, l = t.length; ++i < l; ) {
    var o = t[i], a = void 0;
    a === void 0 && (a = r[o]), n ? ns(e, o, a) : Er(e, o, a);
  }
  return e;
}
var Ts = Math.max;
function fi(r, t, e) {
  return t = Ts(t === void 0 ? r.length - 1 : t, 0), function() {
    for (var s = arguments, n = -1, i = Ts(s.length - t, 0), l = Array(i); ++n < i; )
      l[n] = s[t + n];
    n = -1;
    for (var o = Array(t + 1); ++n < t; )
      o[n] = s[n];
    return o[t] = e(l), Yn(r, this, o);
  };
}
function di(r, t) {
  return ii(fi(r, t, vr), r + "");
}
var gi = 9007199254740991;
function xr(r) {
  return typeof r == "number" && r > -1 && r % 1 == 0 && r <= gi;
}
function ge(r) {
  return r != null && xr(r.length) && !rs(r);
}
function pi(r, t, e) {
  if (!ct(e))
    return !1;
  var s = typeof t;
  return (s == "number" ? ge(e) && Nr(t, e.length) : s == "string" && t in e) ? Xt(e[t], r) : !1;
}
function mi(r) {
  return di(function(t, e) {
    var s = -1, n = e.length, i = n > 1 ? e[n - 1] : void 0, l = n > 2 ? e[2] : void 0;
    for (i = r.length > 3 && typeof i == "function" ? (n--, i) : void 0, l && pi(e[0], e[1], l) && (i = n < 3 ? void 0 : i, n = 1), t = Object(t); ++s < n; ) {
      var o = e[s];
      o && r(t, o, s, i);
    }
    return t;
  });
}
var bi = Object.prototype;
function is(r) {
  var t = r && r.constructor, e = typeof t == "function" && t.prototype || bi;
  return r === e;
}
function yi(r, t) {
  for (var e = -1, s = Array(r); ++e < r; )
    s[e] = t(e);
  return s;
}
var vi = "[object Arguments]";
function qs(r) {
  return Q(r) && _t(r) == vi;
}
var Ar = Object.prototype, Ni = Ar.hasOwnProperty, Ei = Ar.propertyIsEnumerable, _e = qs(/* @__PURE__ */ function() {
  return arguments;
}()) ? qs : function(r) {
  return Q(r) && Ni.call(r, "callee") && !Ei.call(r, "callee");
};
function xi() {
  return !1;
}
var wr = typeof exports == "object" && exports && !exports.nodeType && exports, Ls = wr && typeof module == "object" && module && !module.nodeType && module, Ai = Ls && Ls.exports === wr, Ss = Ai ? Y.Buffer : void 0, wi = Ss ? Ss.isBuffer : void 0, Ht = wi || xi, Ti = "[object Arguments]", qi = "[object Array]", Li = "[object Boolean]", Si = "[object Date]", Ci = "[object Error]", Oi = "[object Function]", ki = "[object Map]", Ii = "[object Number]", Ri = "[object Object]", Bi = "[object RegExp]", _i = "[object Set]", Mi = "[object String]", Di = "[object WeakMap]", $i = "[object ArrayBuffer]", Pi = "[object DataView]", Ui = "[object Float32Array]", ji = "[object Float64Array]", Fi = "[object Int8Array]", Hi = "[object Int16Array]", zi = "[object Int32Array]", Vi = "[object Uint8Array]", Ki = "[object Uint8ClampedArray]", Gi = "[object Uint16Array]", Zi = "[object Uint32Array]", T = {};
T[Ui] = T[ji] = T[Fi] = T[Hi] = T[zi] = T[Vi] = T[Ki] = T[Gi] = T[Zi] = !0;
T[Ti] = T[qi] = T[$i] = T[Li] = T[Pi] = T[Si] = T[Ci] = T[Oi] = T[ki] = T[Ii] = T[Ri] = T[Bi] = T[_i] = T[Mi] = T[Di] = !1;
function Wi(r) {
  return Q(r) && xr(r.length) && !!T[_t(r)];
}
function ls(r) {
  return function(t) {
    return r(t);
  };
}
var Tr = typeof exports == "object" && exports && !exports.nodeType && exports, Pt = Tr && typeof module == "object" && module && !module.nodeType && module, Xi = Pt && Pt.exports === Tr, Ae = Xi && br.process, Ot = function() {
  try {
    var r = Pt && Pt.require && Pt.require("util").types;
    return r || Ae && Ae.binding && Ae.binding("util");
  } catch {
  }
}(), Cs = Ot && Ot.isTypedArray, os = Cs ? ls(Cs) : Wi, Yi = Object.prototype, Ji = Yi.hasOwnProperty;
function qr(r, t) {
  var e = ht(r), s = !e && _e(r), n = !e && !s && Ht(r), i = !e && !s && !n && os(r), l = e || s || n || i, o = l ? yi(r.length, String) : [], a = o.length;
  for (var c in r)
    (t || Ji.call(r, c)) && !(l && // Safari 9 has enumerable `arguments.length` in strict mode.
    (c == "length" || // Node.js 0.10 has enumerable non-index properties on buffers.
    n && (c == "offset" || c == "parent") || // PhantomJS 2 has enumerable non-index properties on typed arrays.
    i && (c == "buffer" || c == "byteLength" || c == "byteOffset") || // Skip index properties.
    Nr(c, a))) && o.push(c);
  return o;
}
function Lr(r, t) {
  return function(e) {
    return r(t(e));
  };
}
var Qi = Lr(Object.keys, Object), tl = Object.prototype, el = tl.hasOwnProperty;
function sl(r) {
  if (!is(r))
    return Qi(r);
  var t = [];
  for (var e in Object(r))
    el.call(r, e) && e != "constructor" && t.push(e);
  return t;
}
function rl(r) {
  return ge(r) ? qr(r) : sl(r);
}
function nl(r) {
  var t = [];
  if (r != null)
    for (var e in Object(r))
      t.push(e);
  return t;
}
var il = Object.prototype, ll = il.hasOwnProperty;
function ol(r) {
  if (!ct(r))
    return nl(r);
  var t = is(r), e = [];
  for (var s in r)
    s == "constructor" && (t || !ll.call(r, s)) || e.push(s);
  return e;
}
function Sr(r) {
  return ge(r) ? qr(r, !0) : ol(r);
}
var zt = pt(Object, "create");
function al() {
  this.__data__ = zt ? zt(null) : {}, this.size = 0;
}
function cl(r) {
  var t = this.has(r) && delete this.__data__[r];
  return this.size -= t ? 1 : 0, t;
}
var ul = "__lodash_hash_undefined__", hl = Object.prototype, fl = hl.hasOwnProperty;
function dl(r) {
  var t = this.__data__;
  if (zt) {
    var e = t[r];
    return e === ul ? void 0 : e;
  }
  return fl.call(t, r) ? t[r] : void 0;
}
var gl = Object.prototype, pl = gl.hasOwnProperty;
function ml(r) {
  var t = this.__data__;
  return zt ? t[r] !== void 0 : pl.call(t, r);
}
var bl = "__lodash_hash_undefined__";
function yl(r, t) {
  var e = this.__data__;
  return this.size += this.has(r) ? 0 : 1, e[r] = zt && t === void 0 ? bl : t, this;
}
function ft(r) {
  var t = -1, e = r == null ? 0 : r.length;
  for (this.clear(); ++t < e; ) {
    var s = r[t];
    this.set(s[0], s[1]);
  }
}
ft.prototype.clear = al;
ft.prototype.delete = cl;
ft.prototype.get = dl;
ft.prototype.has = ml;
ft.prototype.set = yl;
function vl() {
  this.__data__ = [], this.size = 0;
}
function pe(r, t) {
  for (var e = r.length; e--; )
    if (Xt(r[e][0], t))
      return e;
  return -1;
}
var Nl = Array.prototype, El = Nl.splice;
function xl(r) {
  var t = this.__data__, e = pe(t, r);
  if (e < 0)
    return !1;
  var s = t.length - 1;
  return e == s ? t.pop() : El.call(t, e, 1), --this.size, !0;
}
function Al(r) {
  var t = this.__data__, e = pe(t, r);
  return e < 0 ? void 0 : t[e][1];
}
function wl(r) {
  return pe(this.__data__, r) > -1;
}
function Tl(r, t) {
  var e = this.__data__, s = pe(e, r);
  return s < 0 ? (++this.size, e.push([r, t])) : e[s][1] = t, this;
}
function st(r) {
  var t = -1, e = r == null ? 0 : r.length;
  for (this.clear(); ++t < e; ) {
    var s = r[t];
    this.set(s[0], s[1]);
  }
}
st.prototype.clear = vl;
st.prototype.delete = xl;
st.prototype.get = Al;
st.prototype.has = wl;
st.prototype.set = Tl;
var Vt = pt(Y, "Map");
function ql() {
  this.size = 0, this.__data__ = {
    hash: new ft(),
    map: new (Vt || st)(),
    string: new ft()
  };
}
function Ll(r) {
  var t = typeof r;
  return t == "string" || t == "number" || t == "symbol" || t == "boolean" ? r !== "__proto__" : r === null;
}
function me(r, t) {
  var e = r.__data__;
  return Ll(t) ? e[typeof t == "string" ? "string" : "hash"] : e.map;
}
function Sl(r) {
  var t = me(this, r).delete(r);
  return this.size -= t ? 1 : 0, t;
}
function Cl(r) {
  return me(this, r).get(r);
}
function Ol(r) {
  return me(this, r).has(r);
}
function kl(r, t) {
  var e = me(this, r), s = e.size;
  return e.set(r, t), this.size += e.size == s ? 0 : 1, this;
}
function mt(r) {
  var t = -1, e = r == null ? 0 : r.length;
  for (this.clear(); ++t < e; ) {
    var s = r[t];
    this.set(s[0], s[1]);
  }
}
mt.prototype.clear = ql;
mt.prototype.delete = Sl;
mt.prototype.get = Cl;
mt.prototype.has = Ol;
mt.prototype.set = kl;
function Il(r, t) {
  for (var e = -1, s = t.length, n = r.length; ++e < s; )
    r[n + e] = t[e];
  return r;
}
var Cr = Lr(Object.getPrototypeOf, Object), Rl = "[object Object]", Bl = Function.prototype, _l = Object.prototype, Or = Bl.toString, Ml = _l.hasOwnProperty, Dl = Or.call(Object);
function $l(r) {
  if (!Q(r) || _t(r) != Rl)
    return !1;
  var t = Cr(r);
  if (t === null)
    return !0;
  var e = Ml.call(t, "constructor") && t.constructor;
  return typeof e == "function" && e instanceof e && Or.call(e) == Dl;
}
function Pl() {
  this.__data__ = new st(), this.size = 0;
}
function Ul(r) {
  var t = this.__data__, e = t.delete(r);
  return this.size = t.size, e;
}
function jl(r) {
  return this.__data__.get(r);
}
function Fl(r) {
  return this.__data__.has(r);
}
var Hl = 200;
function zl(r, t) {
  var e = this.__data__;
  if (e instanceof st) {
    var s = e.__data__;
    if (!Vt || s.length < Hl - 1)
      return s.push([r, t]), this.size = ++e.size, this;
    e = this.__data__ = new mt(s);
  }
  return e.set(r, t), this.size = e.size, this;
}
function G(r) {
  var t = this.__data__ = new st(r);
  this.size = t.size;
}
G.prototype.clear = Pl;
G.prototype.delete = Ul;
G.prototype.get = jl;
G.prototype.has = Fl;
G.prototype.set = zl;
var kr = typeof exports == "object" && exports && !exports.nodeType && exports, Os = kr && typeof module == "object" && module && !module.nodeType && module, Vl = Os && Os.exports === kr, ks = Vl ? Y.Buffer : void 0, Is = ks ? ks.allocUnsafe : void 0;
function Ir(r, t) {
  if (t)
    return r.slice();
  var e = r.length, s = Is ? Is(e) : new r.constructor(e);
  return r.copy(s), s;
}
function Kl(r, t) {
  for (var e = -1, s = r == null ? 0 : r.length, n = 0, i = []; ++e < s; ) {
    var l = r[e];
    t(l, e, r) && (i[n++] = l);
  }
  return i;
}
function Gl() {
  return [];
}
var Zl = Object.prototype, Wl = Zl.propertyIsEnumerable, Rs = Object.getOwnPropertySymbols, Xl = Rs ? function(r) {
  return r == null ? [] : (r = Object(r), Kl(Rs(r), function(t) {
    return Wl.call(r, t);
  }));
} : Gl;
function Yl(r, t, e) {
  var s = t(r);
  return ht(r) ? s : Il(s, e(r));
}
function Me(r) {
  return Yl(r, rl, Xl);
}
var De = pt(Y, "DataView"), $e = pt(Y, "Promise"), Pe = pt(Y, "Set"), Bs = "[object Map]", Jl = "[object Object]", _s = "[object Promise]", Ms = "[object Set]", Ds = "[object WeakMap]", $s = "[object DataView]", Ql = gt(De), to = gt(Vt), eo = gt($e), so = gt(Pe), ro = gt(Be), D = _t;
(De && D(new De(new ArrayBuffer(1))) != $s || Vt && D(new Vt()) != Bs || $e && D($e.resolve()) != _s || Pe && D(new Pe()) != Ms || Be && D(new Be()) != Ds) && (D = function(r) {
  var t = _t(r), e = t == Jl ? r.constructor : void 0, s = e ? gt(e) : "";
  if (s)
    switch (s) {
      case Ql:
        return $s;
      case to:
        return Bs;
      case eo:
        return _s;
      case so:
        return Ms;
      case ro:
        return Ds;
    }
  return t;
});
var no = Object.prototype, io = no.hasOwnProperty;
function lo(r) {
  var t = r.length, e = new r.constructor(t);
  return t && typeof r[0] == "string" && io.call(r, "index") && (e.index = r.index, e.input = r.input), e;
}
var he = Y.Uint8Array;
function as(r) {
  var t = new r.constructor(r.byteLength);
  return new he(t).set(new he(r)), t;
}
function oo(r, t) {
  var e = as(r.buffer);
  return new r.constructor(e, r.byteOffset, r.byteLength);
}
var ao = /\w*$/;
function co(r) {
  var t = new r.constructor(r.source, ao.exec(r));
  return t.lastIndex = r.lastIndex, t;
}
var Ps = at ? at.prototype : void 0, Us = Ps ? Ps.valueOf : void 0;
function uo(r) {
  return Us ? Object(Us.call(r)) : {};
}
function Rr(r, t) {
  var e = t ? as(r.buffer) : r.buffer;
  return new r.constructor(e, r.byteOffset, r.length);
}
var ho = "[object Boolean]", fo = "[object Date]", go = "[object Map]", po = "[object Number]", mo = "[object RegExp]", bo = "[object Set]", yo = "[object String]", vo = "[object Symbol]", No = "[object ArrayBuffer]", Eo = "[object DataView]", xo = "[object Float32Array]", Ao = "[object Float64Array]", wo = "[object Int8Array]", To = "[object Int16Array]", qo = "[object Int32Array]", Lo = "[object Uint8Array]", So = "[object Uint8ClampedArray]", Co = "[object Uint16Array]", Oo = "[object Uint32Array]";
function ko(r, t, e) {
  var s = r.constructor;
  switch (t) {
    case No:
      return as(r);
    case ho:
    case fo:
      return new s(+r);
    case Eo:
      return oo(r);
    case xo:
    case Ao:
    case wo:
    case To:
    case qo:
    case Lo:
    case So:
    case Co:
    case Oo:
      return Rr(r, e);
    case go:
      return new s();
    case po:
    case yo:
      return new s(r);
    case mo:
      return co(r);
    case bo:
      return new s();
    case vo:
      return uo(r);
  }
}
function Br(r) {
  return typeof r.constructor == "function" && !is(r) ? Xn(Cr(r)) : {};
}
var Io = "[object Map]";
function Ro(r) {
  return Q(r) && D(r) == Io;
}
var js = Ot && Ot.isMap, Bo = js ? ls(js) : Ro, _o = "[object Set]";
function Mo(r) {
  return Q(r) && D(r) == _o;
}
var Fs = Ot && Ot.isSet, Do = Fs ? ls(Fs) : Mo, $o = 1, _r = "[object Arguments]", Po = "[object Array]", Uo = "[object Boolean]", jo = "[object Date]", Fo = "[object Error]", Mr = "[object Function]", Ho = "[object GeneratorFunction]", zo = "[object Map]", Vo = "[object Number]", Dr = "[object Object]", Ko = "[object RegExp]", Go = "[object Set]", Zo = "[object String]", Wo = "[object Symbol]", Xo = "[object WeakMap]", Yo = "[object ArrayBuffer]", Jo = "[object DataView]", Qo = "[object Float32Array]", ta = "[object Float64Array]", ea = "[object Int8Array]", sa = "[object Int16Array]", ra = "[object Int32Array]", na = "[object Uint8Array]", ia = "[object Uint8ClampedArray]", la = "[object Uint16Array]", oa = "[object Uint32Array]", w = {};
w[_r] = w[Po] = w[Yo] = w[Jo] = w[Uo] = w[jo] = w[Qo] = w[ta] = w[ea] = w[sa] = w[ra] = w[zo] = w[Vo] = w[Dr] = w[Ko] = w[Go] = w[Zo] = w[Wo] = w[na] = w[ia] = w[la] = w[oa] = !0;
w[Fo] = w[Mr] = w[Xo] = !1;
function oe(r, t, e, s, n, i) {
  var l, o = t & $o;
  if (l !== void 0)
    return l;
  if (!ct(r))
    return r;
  var a = ht(r);
  if (a)
    l = lo(r);
  else {
    var c = D(r), u = c == Mr || c == Ho;
    if (Ht(r))
      return Ir(r, o);
    if (c == Dr || c == _r || u && !n)
      l = u ? {} : Br(r);
    else {
      if (!w[c])
        return n ? r : {};
      l = ko(r, c, o);
    }
  }
  i || (i = new G());
  var h = i.get(r);
  if (h)
    return h;
  i.set(r, l), Do(r) ? r.forEach(function(g) {
    l.add(oe(g, t, e, g, r, i));
  }) : Bo(r) && r.forEach(function(g, E) {
    l.set(E, oe(g, t, e, E, r, i));
  });
  var d = Me, m = a ? void 0 : d(r);
  return li(m || r, function(g, E) {
    m && (E = g, g = r[E]), Er(l, E, oe(g, t, e, E, r, i));
  }), l;
}
var aa = 1, ca = 4;
function Lt(r) {
  return oe(r, aa | ca);
}
var ua = "__lodash_hash_undefined__";
function ha(r) {
  return this.__data__.set(r, ua), this;
}
function fa(r) {
  return this.__data__.has(r);
}
function fe(r) {
  var t = -1, e = r == null ? 0 : r.length;
  for (this.__data__ = new mt(); ++t < e; )
    this.add(r[t]);
}
fe.prototype.add = fe.prototype.push = ha;
fe.prototype.has = fa;
function da(r, t) {
  for (var e = -1, s = r == null ? 0 : r.length; ++e < s; )
    if (t(r[e], e, r))
      return !0;
  return !1;
}
function ga(r, t) {
  return r.has(t);
}
var pa = 1, ma = 2;
function $r(r, t, e, s, n, i) {
  var l = e & pa, o = r.length, a = t.length;
  if (o != a && !(l && a > o))
    return !1;
  var c = i.get(r), u = i.get(t);
  if (c && u)
    return c == t && u == r;
  var h = -1, d = !0, m = e & ma ? new fe() : void 0;
  for (i.set(r, t), i.set(t, r); ++h < o; ) {
    var g = r[h], E = t[h];
    if (s)
      var y = l ? s(E, g, h, t, r, i) : s(g, E, h, r, t, i);
    if (y !== void 0) {
      if (y)
        continue;
      d = !1;
      break;
    }
    if (m) {
      if (!da(t, function(x, A) {
        if (!ga(m, A) && (g === x || n(g, x, e, s, i)))
          return m.push(A);
      })) {
        d = !1;
        break;
      }
    } else if (!(g === E || n(g, E, e, s, i))) {
      d = !1;
      break;
    }
  }
  return i.delete(r), i.delete(t), d;
}
function ba(r) {
  var t = -1, e = Array(r.size);
  return r.forEach(function(s, n) {
    e[++t] = [n, s];
  }), e;
}
function ya(r) {
  var t = -1, e = Array(r.size);
  return r.forEach(function(s) {
    e[++t] = s;
  }), e;
}
var va = 1, Na = 2, Ea = "[object Boolean]", xa = "[object Date]", Aa = "[object Error]", wa = "[object Map]", Ta = "[object Number]", qa = "[object RegExp]", La = "[object Set]", Sa = "[object String]", Ca = "[object Symbol]", Oa = "[object ArrayBuffer]", ka = "[object DataView]", Hs = at ? at.prototype : void 0, we = Hs ? Hs.valueOf : void 0;
function Ia(r, t, e, s, n, i, l) {
  switch (e) {
    case ka:
      if (r.byteLength != t.byteLength || r.byteOffset != t.byteOffset)
        return !1;
      r = r.buffer, t = t.buffer;
    case Oa:
      return !(r.byteLength != t.byteLength || !i(new he(r), new he(t)));
    case Ea:
    case xa:
    case Ta:
      return Xt(+r, +t);
    case Aa:
      return r.name == t.name && r.message == t.message;
    case qa:
    case Sa:
      return r == t + "";
    case wa:
      var o = ba;
    case La:
      var a = s & va;
      if (o || (o = ya), r.size != t.size && !a)
        return !1;
      var c = l.get(r);
      if (c)
        return c == t;
      s |= Na, l.set(r, t);
      var u = $r(o(r), o(t), s, n, i, l);
      return l.delete(r), u;
    case Ca:
      if (we)
        return we.call(r) == we.call(t);
  }
  return !1;
}
var Ra = 1, Ba = Object.prototype, _a = Ba.hasOwnProperty;
function Ma(r, t, e, s, n, i) {
  var l = e & Ra, o = Me(r), a = o.length, c = Me(t), u = c.length;
  if (a != u && !l)
    return !1;
  for (var h = a; h--; ) {
    var d = o[h];
    if (!(l ? d in t : _a.call(t, d)))
      return !1;
  }
  var m = i.get(r), g = i.get(t);
  if (m && g)
    return m == t && g == r;
  var E = !0;
  i.set(r, t), i.set(t, r);
  for (var y = l; ++h < a; ) {
    d = o[h];
    var x = r[d], A = t[d];
    if (s)
      var q = l ? s(A, x, d, t, r, i) : s(x, A, d, r, t, i);
    if (!(q === void 0 ? x === A || n(x, A, e, s, i) : q)) {
      E = !1;
      break;
    }
    y || (y = d == "constructor");
  }
  if (E && !y) {
    var Nt = r.constructor, V = t.constructor;
    Nt != V && "constructor" in r && "constructor" in t && !(typeof Nt == "function" && Nt instanceof Nt && typeof V == "function" && V instanceof V) && (E = !1);
  }
  return i.delete(r), i.delete(t), E;
}
var Da = 1, zs = "[object Arguments]", Vs = "[object Array]", ee = "[object Object]", $a = Object.prototype, Ks = $a.hasOwnProperty;
function Pa(r, t, e, s, n, i) {
  var l = ht(r), o = ht(t), a = l ? Vs : D(r), c = o ? Vs : D(t);
  a = a == zs ? ee : a, c = c == zs ? ee : c;
  var u = a == ee, h = c == ee, d = a == c;
  if (d && Ht(r)) {
    if (!Ht(t))
      return !1;
    l = !0, u = !1;
  }
  if (d && !u)
    return i || (i = new G()), l || os(r) ? $r(r, t, e, s, n, i) : Ia(r, t, a, e, s, n, i);
  if (!(e & Da)) {
    var m = u && Ks.call(r, "__wrapped__"), g = h && Ks.call(t, "__wrapped__");
    if (m || g) {
      var E = m ? r.value() : r, y = g ? t.value() : t;
      return i || (i = new G()), n(E, y, e, s, i);
    }
  }
  return d ? (i || (i = new G()), Ma(r, t, e, s, n, i)) : !1;
}
function Pr(r, t, e, s, n) {
  return r === t ? !0 : r == null || t == null || !Q(r) && !Q(t) ? r !== r && t !== t : Pa(r, t, e, s, Pr, n);
}
function Ua(r) {
  return function(t, e, s) {
    for (var n = -1, i = Object(t), l = s(t), o = l.length; o--; ) {
      var a = l[++n];
      if (e(i[a], a, i) === !1)
        break;
    }
    return t;
  };
}
var ja = Ua();
function Ue(r, t, e) {
  (e !== void 0 && !Xt(r[t], e) || e === void 0 && !(t in r)) && ns(r, t, e);
}
function Fa(r) {
  return Q(r) && ge(r);
}
function je(r, t) {
  if (!(t === "constructor" && typeof r[t] == "function") && t != "__proto__")
    return r[t];
}
function Ha(r) {
  return hi(r, Sr(r));
}
function za(r, t, e, s, n, i, l) {
  var o = je(r, e), a = je(t, e), c = l.get(a);
  if (c) {
    Ue(r, e, c);
    return;
  }
  var u = i ? i(o, a, e + "", r, t, l) : void 0, h = u === void 0;
  if (h) {
    var d = ht(a), m = !d && Ht(a), g = !d && !m && os(a);
    u = a, d || m || g ? ht(o) ? u = o : Fa(o) ? u = Jn(o) : m ? (h = !1, u = Ir(a, !0)) : g ? (h = !1, u = Rr(a, !0)) : u = [] : $l(a) || _e(a) ? (u = o, _e(o) ? u = Ha(o) : (!ct(o) || rs(o)) && (u = Br(a))) : h = !1;
  }
  h && (l.set(a, u), n(u, a, s, i, l), l.delete(a)), Ue(r, e, u);
}
function Ur(r, t, e, s, n) {
  r !== t && ja(t, function(i, l) {
    if (n || (n = new G()), ct(i))
      za(r, t, l, e, Ur, s, n);
    else {
      var o = s ? s(je(r, l), i, l + "", r, t, n) : void 0;
      o === void 0 && (o = i), Ue(r, l, o);
    }
  }, Sr);
}
function cs(r, t) {
  return Pr(r, t);
}
var ot = mi(function(r, t, e) {
  Ur(r, t, e);
}), N = /* @__PURE__ */ ((r) => (r[r.TYPE = 3] = "TYPE", r[r.LEVEL = 12] = "LEVEL", r[r.ATTRIBUTE = 13] = "ATTRIBUTE", r[r.BLOT = 14] = "BLOT", r[r.INLINE = 7] = "INLINE", r[r.BLOCK = 11] = "BLOCK", r[r.BLOCK_BLOT = 10] = "BLOCK_BLOT", r[r.INLINE_BLOT = 6] = "INLINE_BLOT", r[r.BLOCK_ATTRIBUTE = 9] = "BLOCK_ATTRIBUTE", r[r.INLINE_ATTRIBUTE = 5] = "INLINE_ATTRIBUTE", r[r.ANY = 15] = "ANY", r))(N || {});
class W {
  constructor(t, e, s = {}) {
    this.attrName = t, this.keyName = e;
    const n = N.TYPE & N.ATTRIBUTE;
    this.scope = s.scope != null ? (
      // Ignore type bits, force attribute bit
      s.scope & N.LEVEL | n
    ) : N.ATTRIBUTE, s.whitelist != null && (this.whitelist = s.whitelist);
  }
  static keys(t) {
    return Array.from(t.attributes).map((e) => e.name);
  }
  add(t, e) {
    return this.canAdd(t, e) ? (t.setAttribute(this.keyName, e), !0) : !1;
  }
  canAdd(t, e) {
    return this.whitelist == null ? !0 : typeof e == "string" ? this.whitelist.indexOf(e.replace(/["']/g, "")) > -1 : this.whitelist.indexOf(e) > -1;
  }
  remove(t) {
    t.removeAttribute(this.keyName);
  }
  value(t) {
    const e = t.getAttribute(this.keyName);
    return this.canAdd(t, e) && e ? e : "";
  }
}
class St extends Error {
  constructor(t) {
    t = "[Parchment] " + t, super(t), this.message = t, this.name = this.constructor.name;
  }
}
const jr = class Fe {
  constructor() {
    this.attributes = {}, this.classes = {}, this.tags = {}, this.types = {};
  }
  static find(t, e = !1) {
    if (t == null)
      return null;
    if (this.blots.has(t))
      return this.blots.get(t) || null;
    if (e) {
      let s = null;
      try {
        s = t.parentNode;
      } catch {
        return null;
      }
      return this.find(s, e);
    }
    return null;
  }
  create(t, e, s) {
    const n = this.query(e);
    if (n == null)
      throw new St(`Unable to create ${e} blot`);
    const i = n, l = (
      // @ts-expect-error Fix me later
      e instanceof Node || e.nodeType === Node.TEXT_NODE ? e : i.create(s)
    ), o = new i(t, l, s);
    return Fe.blots.set(o.domNode, o), o;
  }
  find(t, e = !1) {
    return Fe.find(t, e);
  }
  query(t, e = N.ANY) {
    let s;
    return typeof t == "string" ? s = this.types[t] || this.attributes[t] : t instanceof Text || t.nodeType === Node.TEXT_NODE ? s = this.types.text : typeof t == "number" ? t & N.LEVEL & N.BLOCK ? s = this.types.block : t & N.LEVEL & N.INLINE && (s = this.types.inline) : t instanceof Element && ((t.getAttribute("class") || "").split(/\s+/).some((n) => (s = this.classes[n], !!s)), s = s || this.tags[t.tagName]), s == null ? null : "scope" in s && e & N.LEVEL & s.scope && e & N.TYPE & s.scope ? s : null;
  }
  register(...t) {
    return t.map((e) => {
      const s = "blotName" in e, n = "attrName" in e;
      if (!s && !n)
        throw new St("Invalid definition");
      if (s && e.blotName === "abstract")
        throw new St("Cannot register abstract class");
      const i = s ? e.blotName : n ? e.attrName : void 0;
      return this.types[i] = e, n ? typeof e.keyName == "string" && (this.attributes[e.keyName] = e) : s && (e.className && (this.classes[e.className] = e), e.tagName && (Array.isArray(e.tagName) ? e.tagName = e.tagName.map((l) => l.toUpperCase()) : e.tagName = e.tagName.toUpperCase(), (Array.isArray(e.tagName) ? e.tagName : [e.tagName]).forEach((l) => {
        (this.tags[l] == null || e.className == null) && (this.tags[l] = e);
      }))), e;
    });
  }
};
jr.blots = /* @__PURE__ */ new WeakMap();
let kt = jr;
function Gs(r, t) {
  return (r.getAttribute("class") || "").split(/\s+/).filter((e) => e.indexOf(`${t}-`) === 0);
}
class Va extends W {
  static keys(t) {
    return (t.getAttribute("class") || "").split(/\s+/).map((e) => e.split("-").slice(0, -1).join("-"));
  }
  add(t, e) {
    return this.canAdd(t, e) ? (this.remove(t), t.classList.add(`${this.keyName}-${e}`), !0) : !1;
  }
  remove(t) {
    Gs(t, this.keyName).forEach((e) => {
      t.classList.remove(e);
    }), t.classList.length === 0 && t.removeAttribute("class");
  }
  value(t) {
    const e = (Gs(t, this.keyName)[0] || "").slice(this.keyName.length + 1);
    return this.canAdd(t, e) ? e : "";
  }
}
const F = Va;
function Te(r) {
  const t = r.split("-"), e = t.slice(1).map((s) => s[0].toUpperCase() + s.slice(1)).join("");
  return t[0] + e;
}
class Ka extends W {
  static keys(t) {
    return (t.getAttribute("style") || "").split(";").map((e) => e.split(":")[0].trim());
  }
  add(t, e) {
    return this.canAdd(t, e) ? (t.style[Te(this.keyName)] = e, !0) : !1;
  }
  remove(t) {
    t.style[Te(this.keyName)] = "", t.getAttribute("style") || t.removeAttribute("style");
  }
  value(t) {
    const e = t.style[Te(this.keyName)];
    return this.canAdd(t, e) ? e : "";
  }
}
const ut = Ka;
class Ga {
  constructor(t) {
    this.attributes = {}, this.domNode = t, this.build();
  }
  attribute(t, e) {
    e ? t.add(this.domNode, e) && (t.value(this.domNode) != null ? this.attributes[t.attrName] = t : delete this.attributes[t.attrName]) : (t.remove(this.domNode), delete this.attributes[t.attrName]);
  }
  build() {
    this.attributes = {};
    const t = kt.find(this.domNode);
    if (t == null)
      return;
    const e = W.keys(this.domNode), s = F.keys(this.domNode), n = ut.keys(this.domNode);
    e.concat(s).concat(n).forEach((i) => {
      const l = t.scroll.query(i, N.ATTRIBUTE);
      l instanceof W && (this.attributes[l.attrName] = l);
    });
  }
  copy(t) {
    Object.keys(this.attributes).forEach((e) => {
      const s = this.attributes[e].value(this.domNode);
      t.format(e, s);
    });
  }
  move(t) {
    this.copy(t), Object.keys(this.attributes).forEach((e) => {
      this.attributes[e].remove(this.domNode);
    }), this.attributes = {};
  }
  values() {
    return Object.keys(this.attributes).reduce(
      (t, e) => (t[e] = this.attributes[e].value(this.domNode), t),
      {}
    );
  }
}
const be = Ga, Fr = class {
  constructor(t, e) {
    this.scroll = t, this.domNode = e, kt.blots.set(e, this), this.prev = null, this.next = null;
  }
  static create(t) {
    if (this.tagName == null)
      throw new St("Blot definition missing tagName");
    let e, s;
    return Array.isArray(this.tagName) ? (typeof t == "string" ? (s = t.toUpperCase(), parseInt(s, 10).toString() === s && (s = parseInt(s, 10))) : typeof t == "number" && (s = t), typeof s == "number" ? e = document.createElement(this.tagName[s - 1]) : s && this.tagName.indexOf(s) > -1 ? e = document.createElement(s) : e = document.createElement(this.tagName[0])) : e = document.createElement(this.tagName), this.className && e.classList.add(this.className), e;
  }
  // Hack for accessing inherited static methods
  get statics() {
    return this.constructor;
  }
  attach() {
  }
  clone() {
    const t = this.domNode.cloneNode(!1);
    return this.scroll.create(t);
  }
  detach() {
    this.parent != null && this.parent.removeChild(this), kt.blots.delete(this.domNode);
  }
  deleteAt(t, e) {
    this.isolate(t, e).remove();
  }
  formatAt(t, e, s, n) {
    const i = this.isolate(t, e);
    if (this.scroll.query(s, N.BLOT) != null && n)
      i.wrap(s, n);
    else if (this.scroll.query(s, N.ATTRIBUTE) != null) {
      const l = this.scroll.create(this.statics.scope);
      i.wrap(l), l.format(s, n);
    }
  }
  insertAt(t, e, s) {
    const n = s == null ? this.scroll.create("text", e) : this.scroll.create(e, s), i = this.split(t);
    this.parent.insertBefore(n, i || void 0);
  }
  isolate(t, e) {
    const s = this.split(t);
    if (s == null)
      throw new Error("Attempt to isolate at end");
    return s.split(e), s;
  }
  length() {
    return 1;
  }
  offset(t = this.parent) {
    return this.parent == null || this === t ? 0 : this.parent.children.offset(this) + this.parent.offset(t);
  }
  optimize(t) {
    this.statics.requiredContainer && !(this.parent instanceof this.statics.requiredContainer) && this.wrap(this.statics.requiredContainer.blotName);
  }
  remove() {
    this.domNode.parentNode != null && this.domNode.parentNode.removeChild(this.domNode), this.detach();
  }
  replaceWith(t, e) {
    const s = typeof t == "string" ? this.scroll.create(t, e) : t;
    return this.parent != null && (this.parent.insertBefore(s, this.next || void 0), this.remove()), s;
  }
  split(t, e) {
    return t === 0 ? this : this.next;
  }
  update(t, e) {
  }
  wrap(t, e) {
    const s = typeof t == "string" ? this.scroll.create(t, e) : t;
    if (this.parent != null && this.parent.insertBefore(s, this.next || void 0), typeof s.appendChild != "function")
      throw new St(`Cannot wrap ${t}`);
    return s.appendChild(this), s;
  }
};
Fr.blotName = "abstract";
let Hr = Fr;
const zr = class extends Hr {
  /**
   * Returns the value represented by domNode if it is this Blot's type
   * No checking that domNode can represent this Blot type is required so
   * applications needing it should check externally before calling.
   */
  static value(t) {
    return !0;
  }
  /**
   * Given location represented by node and offset from DOM Selection Range,
   * return index to that location.
   */
  index(t, e) {
    return this.domNode === t || this.domNode.compareDocumentPosition(t) & Node.DOCUMENT_POSITION_CONTAINED_BY ? Math.min(e, 1) : -1;
  }
  /**
   * Given index to location within blot, return node and offset representing
   * that location, consumable by DOM Selection Range
   */
  position(t, e) {
    let s = Array.from(this.parent.domNode.childNodes).indexOf(this.domNode);
    return t > 0 && (s += 1), [this.parent.domNode, s];
  }
  /**
   * Return value represented by this blot
   * Should not change without interaction from API or
   * user change detectable by update()
   */
  value() {
    return {
      [this.statics.blotName]: this.statics.value(this.domNode) || !0
    };
  }
};
zr.scope = N.INLINE_BLOT;
let Za = zr;
const S = Za;
class Wa {
  constructor() {
    this.head = null, this.tail = null, this.length = 0;
  }
  append(...t) {
    if (this.insertBefore(t[0], null), t.length > 1) {
      const e = t.slice(1);
      this.append(...e);
    }
  }
  at(t) {
    const e = this.iterator();
    let s = e();
    for (; s && t > 0; )
      t -= 1, s = e();
    return s;
  }
  contains(t) {
    const e = this.iterator();
    let s = e();
    for (; s; ) {
      if (s === t)
        return !0;
      s = e();
    }
    return !1;
  }
  indexOf(t) {
    const e = this.iterator();
    let s = e(), n = 0;
    for (; s; ) {
      if (s === t)
        return n;
      n += 1, s = e();
    }
    return -1;
  }
  insertBefore(t, e) {
    t != null && (this.remove(t), t.next = e, e != null ? (t.prev = e.prev, e.prev != null && (e.prev.next = t), e.prev = t, e === this.head && (this.head = t)) : this.tail != null ? (this.tail.next = t, t.prev = this.tail, this.tail = t) : (t.prev = null, this.head = this.tail = t), this.length += 1);
  }
  offset(t) {
    let e = 0, s = this.head;
    for (; s != null; ) {
      if (s === t)
        return e;
      e += s.length(), s = s.next;
    }
    return -1;
  }
  remove(t) {
    this.contains(t) && (t.prev != null && (t.prev.next = t.next), t.next != null && (t.next.prev = t.prev), t === this.head && (this.head = t.next), t === this.tail && (this.tail = t.prev), this.length -= 1);
  }
  iterator(t = this.head) {
    return () => {
      const e = t;
      return t != null && (t = t.next), e;
    };
  }
  find(t, e = !1) {
    const s = this.iterator();
    let n = s();
    for (; n; ) {
      const i = n.length();
      if (t < i || e && t === i && (n.next == null || n.next.length() !== 0))
        return [n, t];
      t -= i, n = s();
    }
    return [null, 0];
  }
  forEach(t) {
    const e = this.iterator();
    let s = e();
    for (; s; )
      t(s), s = e();
  }
  forEachAt(t, e, s) {
    if (e <= 0)
      return;
    const [n, i] = this.find(t);
    let l = t - i;
    const o = this.iterator(n);
    let a = o();
    for (; a && l < t + e; ) {
      const c = a.length();
      t > l ? s(
        a,
        t - l,
        Math.min(e, l + c - t)
      ) : s(a, 0, Math.min(c, t + e - l)), l += c, a = o();
    }
  }
  map(t) {
    return this.reduce((e, s) => (e.push(t(s)), e), []);
  }
  reduce(t, e) {
    const s = this.iterator();
    let n = s();
    for (; n; )
      e = t(e, n), n = s();
    return e;
  }
}
function Zs(r, t) {
  const e = t.find(r);
  if (e)
    return e;
  try {
    return t.create(r);
  } catch {
    const s = t.create(N.INLINE);
    return Array.from(r.childNodes).forEach((n) => {
      s.domNode.appendChild(n);
    }), r.parentNode && r.parentNode.replaceChild(s.domNode, r), s.attach(), s;
  }
}
const Vr = class nt extends Hr {
  constructor(t, e) {
    super(t, e), this.uiNode = null, this.build();
  }
  appendChild(t) {
    this.insertBefore(t);
  }
  attach() {
    super.attach(), this.children.forEach((t) => {
      t.attach();
    });
  }
  attachUI(t) {
    this.uiNode != null && this.uiNode.remove(), this.uiNode = t, nt.uiClass && this.uiNode.classList.add(nt.uiClass), this.uiNode.setAttribute("contenteditable", "false"), this.domNode.insertBefore(this.uiNode, this.domNode.firstChild);
  }
  /**
   * Called during construction, should fill its own children LinkedList.
   */
  build() {
    this.children = new Wa(), Array.from(this.domNode.childNodes).filter((t) => t !== this.uiNode).reverse().forEach((t) => {
      try {
        const e = Zs(t, this.scroll);
        this.insertBefore(e, this.children.head || void 0);
      } catch (e) {
        if (e instanceof St)
          return;
        throw e;
      }
    });
  }
  deleteAt(t, e) {
    if (t === 0 && e === this.length())
      return this.remove();
    this.children.forEachAt(t, e, (s, n, i) => {
      s.deleteAt(n, i);
    });
  }
  descendant(t, e = 0) {
    const [s, n] = this.children.find(e);
    return t.blotName == null && t(s) || t.blotName != null && s instanceof t ? [s, n] : s instanceof nt ? s.descendant(t, n) : [null, -1];
  }
  descendants(t, e = 0, s = Number.MAX_VALUE) {
    let n = [], i = s;
    return this.children.forEachAt(
      e,
      s,
      (l, o, a) => {
        (t.blotName == null && t(l) || t.blotName != null && l instanceof t) && n.push(l), l instanceof nt && (n = n.concat(
          l.descendants(t, o, i)
        )), i -= a;
      }
    ), n;
  }
  detach() {
    this.children.forEach((t) => {
      t.detach();
    }), super.detach();
  }
  enforceAllowedChildren() {
    let t = !1;
    this.children.forEach((e) => {
      t || this.statics.allowedChildren.some(
        (s) => e instanceof s
      ) || (e.statics.scope === N.BLOCK_BLOT ? (e.next != null && this.splitAfter(e), e.prev != null && this.splitAfter(e.prev), e.parent.unwrap(), t = !0) : e instanceof nt ? e.unwrap() : e.remove());
    });
  }
  formatAt(t, e, s, n) {
    this.children.forEachAt(t, e, (i, l, o) => {
      i.formatAt(l, o, s, n);
    });
  }
  insertAt(t, e, s) {
    const [n, i] = this.children.find(t);
    if (n)
      n.insertAt(i, e, s);
    else {
      const l = s == null ? this.scroll.create("text", e) : this.scroll.create(e, s);
      this.appendChild(l);
    }
  }
  insertBefore(t, e) {
    t.parent != null && t.parent.children.remove(t);
    let s = null;
    this.children.insertBefore(t, e || null), t.parent = this, e != null && (s = e.domNode), (this.domNode.parentNode !== t.domNode || this.domNode.nextSibling !== s) && this.domNode.insertBefore(t.domNode, s), t.attach();
  }
  length() {
    return this.children.reduce((t, e) => t + e.length(), 0);
  }
  moveChildren(t, e) {
    this.children.forEach((s) => {
      t.insertBefore(s, e);
    });
  }
  optimize(t) {
    if (super.optimize(t), this.enforceAllowedChildren(), this.uiNode != null && this.uiNode !== this.domNode.firstChild && this.domNode.insertBefore(this.uiNode, this.domNode.firstChild), this.children.length === 0)
      if (this.statics.defaultChild != null) {
        const e = this.scroll.create(this.statics.defaultChild.blotName);
        this.appendChild(e);
      } else
        this.remove();
  }
  path(t, e = !1) {
    const [s, n] = this.children.find(t, e), i = [[this, t]];
    return s instanceof nt ? i.concat(s.path(n, e)) : (s != null && i.push([s, n]), i);
  }
  removeChild(t) {
    this.children.remove(t);
  }
  replaceWith(t, e) {
    const s = typeof t == "string" ? this.scroll.create(t, e) : t;
    return s instanceof nt && this.moveChildren(s), super.replaceWith(s);
  }
  split(t, e = !1) {
    if (!e) {
      if (t === 0)
        return this;
      if (t === this.length())
        return this.next;
    }
    const s = this.clone();
    return this.parent && this.parent.insertBefore(s, this.next || void 0), this.children.forEachAt(t, this.length(), (n, i, l) => {
      const o = n.split(i, e);
      o != null && s.appendChild(o);
    }), s;
  }
  splitAfter(t) {
    const e = this.clone();
    for (; t.next != null; )
      e.appendChild(t.next);
    return this.parent && this.parent.insertBefore(e, this.next || void 0), e;
  }
  unwrap() {
    this.parent && this.moveChildren(this.parent, this.next || void 0), this.remove();
  }
  update(t, e) {
    const s = [], n = [];
    t.forEach((i) => {
      i.target === this.domNode && i.type === "childList" && (s.push(...i.addedNodes), n.push(...i.removedNodes));
    }), n.forEach((i) => {
      if (i.parentNode != null && // @ts-expect-error Fix me later
      i.tagName !== "IFRAME" && document.body.compareDocumentPosition(i) & Node.DOCUMENT_POSITION_CONTAINED_BY)
        return;
      const l = this.scroll.find(i);
      l != null && (l.domNode.parentNode == null || l.domNode.parentNode === this.domNode) && l.detach();
    }), s.filter((i) => i.parentNode === this.domNode && i !== this.uiNode).sort((i, l) => i === l ? 0 : i.compareDocumentPosition(l) & Node.DOCUMENT_POSITION_FOLLOWING ? 1 : -1).forEach((i) => {
      let l = null;
      i.nextSibling != null && (l = this.scroll.find(i.nextSibling));
      const o = Zs(i, this.scroll);
      (o.next !== l || o.next == null) && (o.parent != null && o.parent.removeChild(this), this.insertBefore(o, l || void 0));
    }), this.enforceAllowedChildren();
  }
};
Vr.uiClass = "";
let Xa = Vr;
const U = Xa;
function Ya(r, t) {
  if (Object.keys(r).length !== Object.keys(t).length)
    return !1;
  for (const e in r)
    if (r[e] !== t[e])
      return !1;
  return !0;
}
const Et = class xt extends U {
  static create(t) {
    return super.create(t);
  }
  static formats(t, e) {
    const s = e.query(xt.blotName);
    if (!(s != null && t.tagName === s.tagName)) {
      if (typeof this.tagName == "string")
        return !0;
      if (Array.isArray(this.tagName))
        return t.tagName.toLowerCase();
    }
  }
  constructor(t, e) {
    super(t, e), this.attributes = new be(this.domNode);
  }
  format(t, e) {
    if (t === this.statics.blotName && !e)
      this.children.forEach((s) => {
        s instanceof xt || (s = s.wrap(xt.blotName, !0)), this.attributes.copy(s);
      }), this.unwrap();
    else {
      const s = this.scroll.query(t, N.INLINE);
      if (s == null)
        return;
      s instanceof W ? this.attributes.attribute(s, e) : e && (t !== this.statics.blotName || this.formats()[t] !== e) && this.replaceWith(t, e);
    }
  }
  formats() {
    const t = this.attributes.values(), e = this.statics.formats(this.domNode, this.scroll);
    return e != null && (t[this.statics.blotName] = e), t;
  }
  formatAt(t, e, s, n) {
    this.formats()[s] != null || this.scroll.query(s, N.ATTRIBUTE) ? this.isolate(t, e).format(s, n) : super.formatAt(t, e, s, n);
  }
  optimize(t) {
    super.optimize(t);
    const e = this.formats();
    if (Object.keys(e).length === 0)
      return this.unwrap();
    const s = this.next;
    s instanceof xt && s.prev === this && Ya(e, s.formats()) && (s.moveChildren(this), s.remove());
  }
  replaceWith(t, e) {
    const s = super.replaceWith(t, e);
    return this.attributes.copy(s), s;
  }
  update(t, e) {
    super.update(t, e), t.some(
      (s) => s.target === this.domNode && s.type === "attributes"
    ) && this.attributes.build();
  }
  wrap(t, e) {
    const s = super.wrap(t, e);
    return s instanceof xt && this.attributes.move(s), s;
  }
};
Et.allowedChildren = [Et, S], Et.blotName = "inline", Et.scope = N.INLINE_BLOT, Et.tagName = "SPAN";
let Ja = Et;
const us = Ja, At = class He extends U {
  static create(t) {
    return super.create(t);
  }
  static formats(t, e) {
    const s = e.query(He.blotName);
    if (!(s != null && t.tagName === s.tagName)) {
      if (typeof this.tagName == "string")
        return !0;
      if (Array.isArray(this.tagName))
        return t.tagName.toLowerCase();
    }
  }
  constructor(t, e) {
    super(t, e), this.attributes = new be(this.domNode);
  }
  format(t, e) {
    const s = this.scroll.query(t, N.BLOCK);
    s != null && (s instanceof W ? this.attributes.attribute(s, e) : t === this.statics.blotName && !e ? this.replaceWith(He.blotName) : e && (t !== this.statics.blotName || this.formats()[t] !== e) && this.replaceWith(t, e));
  }
  formats() {
    const t = this.attributes.values(), e = this.statics.formats(this.domNode, this.scroll);
    return e != null && (t[this.statics.blotName] = e), t;
  }
  formatAt(t, e, s, n) {
    this.scroll.query(s, N.BLOCK) != null ? this.format(s, n) : super.formatAt(t, e, s, n);
  }
  insertAt(t, e, s) {
    if (s == null || this.scroll.query(e, N.INLINE) != null)
      super.insertAt(t, e, s);
    else {
      const n = this.split(t);
      if (n != null) {
        const i = this.scroll.create(e, s);
        n.parent.insertBefore(i, n);
      } else
        throw new Error("Attempt to insertAt after block boundaries");
    }
  }
  replaceWith(t, e) {
    const s = super.replaceWith(t, e);
    return this.attributes.copy(s), s;
  }
  update(t, e) {
    super.update(t, e), t.some(
      (s) => s.target === this.domNode && s.type === "attributes"
    ) && this.attributes.build();
  }
};
At.blotName = "block", At.scope = N.BLOCK_BLOT, At.tagName = "P", At.allowedChildren = [
  us,
  At,
  S
];
let Qa = At;
const Kt = Qa, ze = class extends U {
  checkMerge() {
    return this.next !== null && this.next.statics.blotName === this.statics.blotName;
  }
  deleteAt(t, e) {
    super.deleteAt(t, e), this.enforceAllowedChildren();
  }
  formatAt(t, e, s, n) {
    super.formatAt(t, e, s, n), this.enforceAllowedChildren();
  }
  insertAt(t, e, s) {
    super.insertAt(t, e, s), this.enforceAllowedChildren();
  }
  optimize(t) {
    super.optimize(t), this.children.length > 0 && this.next != null && this.checkMerge() && (this.next.moveChildren(this), this.next.remove());
  }
};
ze.blotName = "container", ze.scope = N.BLOCK_BLOT;
let tc = ze;
const ye = tc;
class ec extends S {
  static formats(t, e) {
  }
  format(t, e) {
    super.formatAt(0, this.length(), t, e);
  }
  formatAt(t, e, s, n) {
    t === 0 && e === this.length() ? this.format(s, n) : super.formatAt(t, e, s, n);
  }
  formats() {
    return this.statics.formats(this.domNode, this.scroll);
  }
}
const O = ec, sc = {
  attributes: !0,
  characterData: !0,
  characterDataOldValue: !0,
  childList: !0,
  subtree: !0
}, rc = 100, wt = class extends U {
  constructor(t, e) {
    super(null, e), this.registry = t, this.scroll = this, this.build(), this.observer = new MutationObserver((s) => {
      this.update(s);
    }), this.observer.observe(this.domNode, sc), this.attach();
  }
  create(t, e) {
    return this.registry.create(this, t, e);
  }
  find(t, e = !1) {
    const s = this.registry.find(t, e);
    return s ? s.scroll === this ? s : e ? this.find(s.scroll.domNode.parentNode, !0) : null : null;
  }
  query(t, e = N.ANY) {
    return this.registry.query(t, e);
  }
  register(...t) {
    return this.registry.register(...t);
  }
  build() {
    this.scroll != null && super.build();
  }
  detach() {
    super.detach(), this.observer.disconnect();
  }
  deleteAt(t, e) {
    this.update(), t === 0 && e === this.length() ? this.children.forEach((s) => {
      s.remove();
    }) : super.deleteAt(t, e);
  }
  formatAt(t, e, s, n) {
    this.update(), super.formatAt(t, e, s, n);
  }
  insertAt(t, e, s) {
    this.update(), super.insertAt(t, e, s);
  }
  optimize(t = [], e = {}) {
    super.optimize(e);
    const s = e.mutationsMap || /* @__PURE__ */ new WeakMap();
    let n = Array.from(this.observer.takeRecords());
    for (; n.length > 0; )
      t.push(n.pop());
    const i = (a, c = !0) => {
      a == null || a === this || a.domNode.parentNode != null && (s.has(a.domNode) || s.set(a.domNode, []), c && i(a.parent));
    }, l = (a) => {
      s.has(a.domNode) && (a instanceof U && a.children.forEach(l), s.delete(a.domNode), a.optimize(e));
    };
    let o = t;
    for (let a = 0; o.length > 0; a += 1) {
      if (a >= rc)
        throw new Error("[Parchment] Maximum optimize iterations reached");
      for (o.forEach((c) => {
        const u = this.find(c.target, !0);
        u != null && (u.domNode === c.target && (c.type === "childList" ? (i(this.find(c.previousSibling, !1)), Array.from(c.addedNodes).forEach((h) => {
          const d = this.find(h, !1);
          i(d, !1), d instanceof U && d.children.forEach((m) => {
            i(m, !1);
          });
        })) : c.type === "attributes" && i(u.prev)), i(u));
      }), this.children.forEach(l), o = Array.from(this.observer.takeRecords()), n = o.slice(); n.length > 0; )
        t.push(n.pop());
    }
  }
  update(t, e = {}) {
    t = t || this.observer.takeRecords();
    const s = /* @__PURE__ */ new WeakMap();
    t.map((n) => {
      const i = this.find(n.target, !0);
      return i == null ? null : s.has(i.domNode) ? (s.get(i.domNode).push(n), null) : (s.set(i.domNode, [n]), i);
    }).forEach((n) => {
      n != null && n !== this && s.has(n.domNode) && n.update(s.get(n.domNode) || [], e);
    }), e.mutationsMap = s, s.has(this.domNode) && super.update(s.get(this.domNode), e), this.optimize(t, e);
  }
};
wt.blotName = "scroll", wt.defaultChild = Kt, wt.allowedChildren = [Kt, ye], wt.scope = N.BLOCK_BLOT, wt.tagName = "DIV";
let nc = wt;
const hs = nc, Ve = class Kr extends S {
  static create(t) {
    return document.createTextNode(t);
  }
  static value(t) {
    return t.data;
  }
  constructor(t, e) {
    super(t, e), this.text = this.statics.value(this.domNode);
  }
  deleteAt(t, e) {
    this.domNode.data = this.text = this.text.slice(0, t) + this.text.slice(t + e);
  }
  index(t, e) {
    return this.domNode === t ? e : -1;
  }
  insertAt(t, e, s) {
    s == null ? (this.text = this.text.slice(0, t) + e + this.text.slice(t), this.domNode.data = this.text) : super.insertAt(t, e, s);
  }
  length() {
    return this.text.length;
  }
  optimize(t) {
    super.optimize(t), this.text = this.statics.value(this.domNode), this.text.length === 0 ? this.remove() : this.next instanceof Kr && this.next.prev === this && (this.insertAt(this.length(), this.next.value()), this.next.remove());
  }
  position(t, e = !1) {
    return [this.domNode, t];
  }
  split(t, e = !1) {
    if (!e) {
      if (t === 0)
        return this;
      if (t === this.length())
        return this.next;
    }
    const s = this.scroll.create(this.domNode.splitText(t));
    return this.parent.insertBefore(s, this.next || void 0), this.text = this.statics.value(this.domNode), s;
  }
  update(t, e) {
    t.some((s) => s.type === "characterData" && s.target === this.domNode) && (this.text = this.statics.value(this.domNode));
  }
  value() {
    return this.text;
  }
};
Ve.blotName = "text", Ve.scope = N.INLINE_BLOT;
let ic = Ve;
const de = ic, lc = /* @__PURE__ */ Object.freeze(/* @__PURE__ */ Object.defineProperty({
  __proto__: null,
  Attributor: W,
  AttributorStore: be,
  BlockBlot: Kt,
  ClassAttributor: F,
  ContainerBlot: ye,
  EmbedBlot: O,
  InlineBlot: us,
  LeafBlot: S,
  ParentBlot: U,
  Registry: kt,
  Scope: N,
  ScrollBlot: hs,
  StyleAttributor: ut,
  TextBlot: de
}, Symbol.toStringTag, { value: "Module" }));
class H extends O {
  static value() {
  }
  optimize() {
    (this.prev || this.next) && this.remove();
  }
  length() {
    return 0;
  }
  value() {
    return "";
  }
}
H.blotName = "break";
H.tagName = "BR";
let j = class extends de {
};
function ve(r) {
  return r.replace(/[&<>"']/g, (t) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;"
  })[t]);
}
const K = class K extends us {
  static compare(t, e) {
    const s = K.order.indexOf(t), n = K.order.indexOf(e);
    return s >= 0 || n >= 0 ? s - n : t === e ? 0 : t < e ? -1 : 1;
  }
  formatAt(t, e, s, n) {
    if (K.compare(this.statics.blotName, s) < 0 && this.scroll.query(s, N.BLOT)) {
      const i = this.isolate(t, e);
      n && i.wrap(s, n);
    } else
      super.formatAt(t, e, s, n);
  }
  optimize(t) {
    if (super.optimize(t), this.parent instanceof K && K.compare(this.statics.blotName, this.parent.statics.blotName) > 0) {
      const e = this.parent.isolate(this.offset(), this.length());
      this.moveChildren(e), e.wrap(this);
    }
  }
};
p(K, "allowedChildren", [K, H, O, j]), // Lower index means deeper in the DOM tree, since not found (-1) is for embeds
p(K, "order", [
  "cursor",
  "inline",
  // Must be lower
  "link",
  // Chrome wants <a> to be lower
  "underline",
  "strike",
  "italic",
  "bold",
  "script",
  "code"
  // Must be higher
]);
let X = K;
const Ws = 1;
class L extends Kt {
  constructor() {
    super(...arguments);
    p(this, "cache", {});
  }
  delta() {
    return this.cache.delta == null && (this.cache.delta = Gr(this)), this.cache.delta;
  }
  deleteAt(e, s) {
    super.deleteAt(e, s), this.cache = {};
  }
  formatAt(e, s, n, i) {
    s <= 0 || (this.scroll.query(n, N.BLOCK) ? e + s === this.length() && this.format(n, i) : super.formatAt(e, Math.min(s, this.length() - e - 1), n, i), this.cache = {});
  }
  insertAt(e, s, n) {
    if (n != null) {
      super.insertAt(e, s, n), this.cache = {};
      return;
    }
    if (s.length === 0)
      return;
    const i = s.split(`
`), l = i.shift();
    l.length > 0 && (e < this.length() - 1 || this.children.tail == null ? super.insertAt(Math.min(e, this.length() - 1), l) : this.children.tail.insertAt(this.children.tail.length(), l), this.cache = {});
    let o = this;
    i.reduce((a, c) => (o = o.split(a, !0), o.insertAt(0, c), c.length), e + l.length);
  }
  insertBefore(e, s) {
    const {
      head: n
    } = this.children;
    super.insertBefore(e, s), n instanceof H && n.remove(), this.cache = {};
  }
  length() {
    return this.cache.length == null && (this.cache.length = super.length() + Ws), this.cache.length;
  }
  moveChildren(e, s) {
    super.moveChildren(e, s), this.cache = {};
  }
  optimize(e) {
    super.optimize(e), this.cache = {};
  }
  path(e) {
    return super.path(e, !0);
  }
  removeChild(e) {
    super.removeChild(e), this.cache = {};
  }
  split(e) {
    let s = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1;
    if (s && (e === 0 || e >= this.length() - Ws)) {
      const i = this.clone();
      return e === 0 ? (this.parent.insertBefore(i, this), this) : (this.parent.insertBefore(i, this.next), i);
    }
    const n = super.split(e, s);
    return this.cache = {}, n;
  }
}
L.blotName = "block";
L.tagName = "P";
L.defaultChild = H;
L.allowedChildren = [H, X, O, j];
class B extends O {
  attach() {
    super.attach(), this.attributes = new be(this.domNode);
  }
  delta() {
    return new v().insert(this.value(), {
      ...this.formats(),
      ...this.attributes.values()
    });
  }
  format(t, e) {
    const s = this.scroll.query(t, N.BLOCK_ATTRIBUTE);
    s != null && this.attributes.attribute(s, e);
  }
  formatAt(t, e, s, n) {
    this.format(s, n);
  }
  insertAt(t, e, s) {
    if (s != null) {
      super.insertAt(t, e, s);
      return;
    }
    const n = e.split(`
`), i = n.pop(), l = n.map((a) => {
      const c = this.scroll.create(L.blotName);
      return c.insertAt(0, a), c;
    }), o = this.split(t);
    l.forEach((a) => {
      this.parent.insertBefore(a, o);
    }), i && this.parent.insertBefore(this.scroll.create("text", i), o);
  }
}
B.scope = N.BLOCK_BLOT;
function Gr(r) {
  let t = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !0;
  return r.descendants(S).reduce((e, s) => s.length() === 0 ? e : e.insert(s.value(), I(s, {}, t)), new v()).insert(`
`, I(r));
}
function I(r) {
  let t = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {}, e = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : !0;
  return r == null || ("formats" in r && typeof r.formats == "function" && (t = {
    ...t,
    ...r.formats()
  }, e && delete t["code-token"]), r.parent == null || r.parent.statics.blotName === "scroll" || r.parent.statics.scope !== r.statics.scope) ? t : I(r.parent, t, e);
}
const k = class k extends O {
  // Zero width no break space
  static value() {
  }
  constructor(t, e, s) {
    super(t, e), this.selection = s, this.textNode = document.createTextNode(k.CONTENTS), this.domNode.appendChild(this.textNode), this.savedLength = 0;
  }
  detach() {
    this.parent != null && this.parent.removeChild(this);
  }
  format(t, e) {
    if (this.savedLength !== 0) {
      super.format(t, e);
      return;
    }
    let s = this, n = 0;
    for (; s != null && s.statics.scope !== N.BLOCK_BLOT; )
      n += s.offset(s.parent), s = s.parent;
    s != null && (this.savedLength = k.CONTENTS.length, s.optimize(), s.formatAt(n, k.CONTENTS.length, t, e), this.savedLength = 0);
  }
  index(t, e) {
    return t === this.textNode ? 0 : super.index(t, e);
  }
  length() {
    return this.savedLength;
  }
  position() {
    return [this.textNode, this.textNode.data.length];
  }
  remove() {
    super.remove(), this.parent = null;
  }
  restore() {
    if (this.selection.composing || this.parent == null)
      return null;
    const t = this.selection.getNativeRange();
    for (; this.domNode.lastChild != null && this.domNode.lastChild !== this.textNode; )
      this.domNode.parentNode.insertBefore(this.domNode.lastChild, this.domNode);
    const e = this.prev instanceof j ? this.prev : null, s = e ? e.length() : 0, n = this.next instanceof j ? this.next : null, i = n ? n.text : "", {
      textNode: l
    } = this, o = l.data.split(k.CONTENTS).join("");
    l.data = k.CONTENTS;
    let a;
    if (e)
      a = e, (o || n) && (e.insertAt(e.length(), o + i), n && n.remove());
    else if (n)
      a = n, n.insertAt(0, o);
    else {
      const c = document.createTextNode(o);
      a = this.scroll.create(c), this.parent.insertBefore(a, this);
    }
    if (this.remove(), t) {
      const c = (d, m) => e && d === e.domNode ? m : d === l ? s + m - 1 : n && d === n.domNode ? s + o.length + m : null, u = c(t.start.node, t.start.offset), h = c(t.end.node, t.end.offset);
      if (u !== null && h !== null)
        return {
          startNode: a.domNode,
          startOffset: u,
          endNode: a.domNode,
          endOffset: h
        };
    }
    return null;
  }
  update(t, e) {
    if (t.some((s) => s.type === "characterData" && s.target === this.textNode)) {
      const s = this.restore();
      s && (e.range = s);
    }
  }
  // Avoid .ql-cursor being a descendant of `<a/>`.
  // The reason is Safari pushes down `<a/>` on text insertion.
  // That will cause DOM nodes not sync with the model.
  //
  // For example ({I} is the caret), given the markup:
  //    <a><span class="ql-cursor">\uFEFF{I}</span></a>
  // When typing a char "x", `<a/>` will be pushed down inside the `<span>` first:
  //    <span class="ql-cursor"><a>\uFEFF{I}</a></span>
  // And then "x" will be inserted after `<a/>`:
  //    <span class="ql-cursor"><a>\uFEFF</a>d{I}</span>
  optimize(t) {
    super.optimize(t);
    let {
      parent: e
    } = this;
    for (; e; ) {
      if (e.domNode.tagName === "A") {
        this.savedLength = k.CONTENTS.length, e.isolate(this.offset(e), this.length()).unwrap(), this.savedLength = 0;
        break;
      }
      e = e.parent;
    }
  }
  value() {
    return "";
  }
};
p(k, "blotName", "cursor"), p(k, "className", "ql-cursor"), p(k, "tagName", "span"), p(k, "CONTENTS", "\uFEFF");
let It = k;
var Zr = { exports: {} };
(function(r) {
  var t = Object.prototype.hasOwnProperty, e = "~";
  function s() {
  }
  Object.create && (s.prototype = /* @__PURE__ */ Object.create(null), new s().__proto__ || (e = !1));
  function n(a, c, u) {
    this.fn = a, this.context = c, this.once = u || !1;
  }
  function i(a, c, u, h, d) {
    if (typeof u != "function")
      throw new TypeError("The listener must be a function");
    var m = new n(u, h || a, d), g = e ? e + c : c;
    return a._events[g] ? a._events[g].fn ? a._events[g] = [a._events[g], m] : a._events[g].push(m) : (a._events[g] = m, a._eventsCount++), a;
  }
  function l(a, c) {
    --a._eventsCount === 0 ? a._events = new s() : delete a._events[c];
  }
  function o() {
    this._events = new s(), this._eventsCount = 0;
  }
  o.prototype.eventNames = function() {
    var c = [], u, h;
    if (this._eventsCount === 0)
      return c;
    for (h in u = this._events)
      t.call(u, h) && c.push(e ? h.slice(1) : h);
    return Object.getOwnPropertySymbols ? c.concat(Object.getOwnPropertySymbols(u)) : c;
  }, o.prototype.listeners = function(c) {
    var u = e ? e + c : c, h = this._events[u];
    if (!h)
      return [];
    if (h.fn)
      return [h.fn];
    for (var d = 0, m = h.length, g = new Array(m); d < m; d++)
      g[d] = h[d].fn;
    return g;
  }, o.prototype.listenerCount = function(c) {
    var u = e ? e + c : c, h = this._events[u];
    return h ? h.fn ? 1 : h.length : 0;
  }, o.prototype.emit = function(c, u, h, d, m, g) {
    var E = e ? e + c : c;
    if (!this._events[E])
      return !1;
    var y = this._events[E], x = arguments.length, A, q;
    if (y.fn) {
      switch (y.once && this.removeListener(c, y.fn, void 0, !0), x) {
        case 1:
          return y.fn.call(y.context), !0;
        case 2:
          return y.fn.call(y.context, u), !0;
        case 3:
          return y.fn.call(y.context, u, h), !0;
        case 4:
          return y.fn.call(y.context, u, h, d), !0;
        case 5:
          return y.fn.call(y.context, u, h, d, m), !0;
        case 6:
          return y.fn.call(y.context, u, h, d, m, g), !0;
      }
      for (q = 1, A = new Array(x - 1); q < x; q++)
        A[q - 1] = arguments[q];
      y.fn.apply(y.context, A);
    } else {
      var Nt = y.length, V;
      for (q = 0; q < Nt; q++)
        switch (y[q].once && this.removeListener(c, y[q].fn, void 0, !0), x) {
          case 1:
            y[q].fn.call(y[q].context);
            break;
          case 2:
            y[q].fn.call(y[q].context, u);
            break;
          case 3:
            y[q].fn.call(y[q].context, u, h);
            break;
          case 4:
            y[q].fn.call(y[q].context, u, h, d);
            break;
          default:
            if (!A)
              for (V = 1, A = new Array(x - 1); V < x; V++)
                A[V - 1] = arguments[V];
            y[q].fn.apply(y[q].context, A);
        }
    }
    return !0;
  }, o.prototype.on = function(c, u, h) {
    return i(this, c, u, h, !1);
  }, o.prototype.once = function(c, u, h) {
    return i(this, c, u, h, !0);
  }, o.prototype.removeListener = function(c, u, h, d) {
    var m = e ? e + c : c;
    if (!this._events[m])
      return this;
    if (!u)
      return l(this, m), this;
    var g = this._events[m];
    if (g.fn)
      g.fn === u && (!d || g.once) && (!h || g.context === h) && l(this, m);
    else {
      for (var E = 0, y = [], x = g.length; E < x; E++)
        (g[E].fn !== u || d && !g[E].once || h && g[E].context !== h) && y.push(g[E]);
      y.length ? this._events[m] = y.length === 1 ? y[0] : y : l(this, m);
    }
    return this;
  }, o.prototype.removeAllListeners = function(c) {
    var u;
    return c ? (u = e ? e + c : c, this._events[u] && l(this, u)) : (this._events = new s(), this._eventsCount = 0), this;
  }, o.prototype.off = o.prototype.removeListener, o.prototype.addListener = o.prototype.on, o.prefixed = e, o.EventEmitter = o, r.exports = o;
})(Zr);
var oc = Zr.exports;
const ac = /* @__PURE__ */ wn(oc), Ke = /* @__PURE__ */ new WeakMap(), Ge = ["error", "warn", "log", "info"];
let Ze = "warn";
function Wr(r) {
  if (Ze && Ge.indexOf(r) <= Ge.indexOf(Ze)) {
    for (var t = arguments.length, e = new Array(t > 1 ? t - 1 : 0), s = 1; s < t; s++)
      e[s - 1] = arguments[s];
    console[r](...e);
  }
}
function rt(r) {
  return Ge.reduce((t, e) => (t[e] = Wr.bind(console, e, r), t), {});
}
rt.level = (r) => {
  Ze = r;
};
Wr.level = rt.level;
const qe = rt("quill:events"), cc = ["selectionchange", "mousedown", "mouseup", "click"];
cc.forEach((r) => {
  document.addEventListener(r, function() {
    for (var t = arguments.length, e = new Array(t), s = 0; s < t; s++)
      e[s] = arguments[s];
    Array.from(document.querySelectorAll(".ql-container")).forEach((n) => {
      const i = Ke.get(n);
      i && i.emitter && i.emitter.handleDOM(...e);
    });
  });
});
class b extends ac {
  constructor() {
    super(), this.domListeners = {}, this.on("error", qe.error);
  }
  emit() {
    for (var t = arguments.length, e = new Array(t), s = 0; s < t; s++)
      e[s] = arguments[s];
    return qe.log.call(qe, ...e), super.emit(...e);
  }
  handleDOM(t) {
    for (var e = arguments.length, s = new Array(e > 1 ? e - 1 : 0), n = 1; n < e; n++)
      s[n - 1] = arguments[n];
    (this.domListeners[t.type] || []).forEach((i) => {
      let {
        node: l,
        handler: o
      } = i;
      (t.target === l || l.contains(t.target)) && o(t, ...s);
    });
  }
  listenDOM(t, e, s) {
    this.domListeners[t] || (this.domListeners[t] = []), this.domListeners[t].push({
      node: e,
      handler: s
    });
  }
}
p(b, "events", {
  EDITOR_CHANGE: "editor-change",
  SCROLL_BEFORE_UPDATE: "scroll-before-update",
  SCROLL_BLOT_MOUNT: "scroll-blot-mount",
  SCROLL_BLOT_UNMOUNT: "scroll-blot-unmount",
  SCROLL_OPTIMIZE: "scroll-optimize",
  SCROLL_UPDATE: "scroll-update",
  SCROLL_EMBED_UPDATE: "scroll-embed-update",
  SELECTION_CHANGE: "selection-change",
  TEXT_CHANGE: "text-change",
  COMPOSITION_BEFORE_START: "composition-before-start",
  COMPOSITION_START: "composition-start",
  COMPOSITION_BEFORE_END: "composition-before-end",
  COMPOSITION_END: "composition-end"
}), p(b, "sources", {
  API: "api",
  SILENT: "silent",
  USER: "user"
});
const Le = rt("quill:selection");
class dt {
  constructor(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : 0;
    this.index = t, this.length = e;
  }
}
class uc {
  constructor(t, e) {
    this.emitter = e, this.scroll = t, this.composing = !1, this.mouseDown = !1, this.root = this.scroll.domNode, this.cursor = this.scroll.create("cursor", this), this.savedRange = new dt(0, 0), this.lastRange = this.savedRange, this.lastNative = null, this.handleComposition(), this.handleDragging(), this.emitter.listenDOM("selectionchange", document, () => {
      !this.mouseDown && !this.composing && setTimeout(this.update.bind(this, b.sources.USER), 1);
    }), this.emitter.on(b.events.SCROLL_BEFORE_UPDATE, () => {
      if (!this.hasFocus())
        return;
      const s = this.getNativeRange();
      s != null && s.start.node !== this.cursor.textNode && this.emitter.once(b.events.SCROLL_UPDATE, (n, i) => {
        try {
          this.root.contains(s.start.node) && this.root.contains(s.end.node) && this.setNativeRange(s.start.node, s.start.offset, s.end.node, s.end.offset);
          const l = i.some((o) => o.type === "characterData" || o.type === "childList" || o.type === "attributes" && o.target === this.root);
          this.update(l ? b.sources.SILENT : n);
        } catch {
        }
      });
    }), this.emitter.on(b.events.SCROLL_OPTIMIZE, (s, n) => {
      if (n.range) {
        const {
          startNode: i,
          startOffset: l,
          endNode: o,
          endOffset: a
        } = n.range;
        this.setNativeRange(i, l, o, a), this.update(b.sources.SILENT);
      }
    }), this.update(b.sources.SILENT);
  }
  handleComposition() {
    this.emitter.on(b.events.COMPOSITION_BEFORE_START, () => {
      this.composing = !0;
    }), this.emitter.on(b.events.COMPOSITION_END, () => {
      if (this.composing = !1, this.cursor.parent) {
        const t = this.cursor.restore();
        if (!t)
          return;
        setTimeout(() => {
          this.setNativeRange(t.startNode, t.startOffset, t.endNode, t.endOffset);
        }, 1);
      }
    });
  }
  handleDragging() {
    this.emitter.listenDOM("mousedown", document.body, () => {
      this.mouseDown = !0;
    }), this.emitter.listenDOM("mouseup", document.body, () => {
      this.mouseDown = !1, this.update(b.sources.USER);
    });
  }
  focus() {
    this.hasFocus() || (this.root.focus({
      preventScroll: !0
    }), this.setRange(this.savedRange));
  }
  format(t, e) {
    this.scroll.update();
    const s = this.getNativeRange();
    if (!(s == null || !s.native.collapsed || this.scroll.query(t, N.BLOCK))) {
      if (s.start.node !== this.cursor.textNode) {
        const n = this.scroll.find(s.start.node, !1);
        if (n == null)
          return;
        if (n instanceof S) {
          const i = n.split(s.start.offset);
          n.parent.insertBefore(this.cursor, i);
        } else
          n.insertBefore(this.cursor, s.start.node);
        this.cursor.attach();
      }
      this.cursor.format(t, e), this.scroll.optimize(), this.setNativeRange(this.cursor.textNode, this.cursor.textNode.data.length), this.update();
    }
  }
  getBounds(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : 0;
    const s = this.scroll.length();
    t = Math.min(t, s - 1), e = Math.min(t + e, s - 1) - t;
    let n, [i, l] = this.scroll.leaf(t);
    if (i == null)
      return null;
    if (e > 0 && l === i.length()) {
      const [u] = this.scroll.leaf(t + 1);
      if (u) {
        const [h] = this.scroll.line(t), [d] = this.scroll.line(t + 1);
        h === d && (i = u, l = 0);
      }
    }
    [n, l] = i.position(l, !0);
    const o = document.createRange();
    if (e > 0)
      return o.setStart(n, l), [i, l] = this.scroll.leaf(t + e), i == null ? null : ([n, l] = i.position(l, !0), o.setEnd(n, l), o.getBoundingClientRect());
    let a = "left", c;
    if (n instanceof Text) {
      if (!n.data.length)
        return null;
      l < n.data.length ? (o.setStart(n, l), o.setEnd(n, l + 1)) : (o.setStart(n, l - 1), o.setEnd(n, l), a = "right"), c = o.getBoundingClientRect();
    } else {
      if (!(i.domNode instanceof Element))
        return null;
      c = i.domNode.getBoundingClientRect(), l > 0 && (a = "right");
    }
    return {
      bottom: c.top + c.height,
      height: c.height,
      left: c[a],
      right: c[a],
      top: c.top,
      width: 0
    };
  }
  getNativeRange() {
    const t = document.getSelection();
    if (t == null || t.rangeCount <= 0)
      return null;
    const e = t.getRangeAt(0);
    if (e == null)
      return null;
    const s = this.normalizeNative(e);
    return Le.info("getNativeRange", s), s;
  }
  getRange() {
    const t = this.scroll.domNode;
    if ("isConnected" in t && !t.isConnected)
      return [null, null];
    const e = this.getNativeRange();
    return e == null ? [null, null] : [this.normalizedToRange(e), e];
  }
  hasFocus() {
    return document.activeElement === this.root || document.activeElement != null && Se(this.root, document.activeElement);
  }
  normalizedToRange(t) {
    const e = [[t.start.node, t.start.offset]];
    t.native.collapsed || e.push([t.end.node, t.end.offset]);
    const s = e.map((l) => {
      const [o, a] = l, c = this.scroll.find(o, !0), u = c.offset(this.scroll);
      return a === 0 ? u : c instanceof S ? u + c.index(o, a) : u + c.length();
    }), n = Math.min(Math.max(...s), this.scroll.length() - 1), i = Math.min(n, ...s);
    return new dt(i, n - i);
  }
  normalizeNative(t) {
    if (!Se(this.root, t.startContainer) || !t.collapsed && !Se(this.root, t.endContainer))
      return null;
    const e = {
      start: {
        node: t.startContainer,
        offset: t.startOffset
      },
      end: {
        node: t.endContainer,
        offset: t.endOffset
      },
      native: t
    };
    return [e.start, e.end].forEach((s) => {
      let {
        node: n,
        offset: i
      } = s;
      for (; !(n instanceof Text) && n.childNodes.length > 0; )
        if (n.childNodes.length > i)
          n = n.childNodes[i], i = 0;
        else if (n.childNodes.length === i)
          n = n.lastChild, n instanceof Text ? i = n.data.length : n.childNodes.length > 0 ? i = n.childNodes.length : i = n.childNodes.length + 1;
        else
          break;
      s.node = n, s.offset = i;
    }), e;
  }
  rangeToNative(t) {
    const e = this.scroll.length(), s = (n, i) => {
      n = Math.min(e - 1, n);
      const [l, o] = this.scroll.leaf(n);
      return l ? l.position(o, i) : [null, -1];
    };
    return [...s(t.index, !1), ...s(t.index + t.length, !0)];
  }
  setNativeRange(t, e) {
    let s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : t, n = arguments.length > 3 && arguments[3] !== void 0 ? arguments[3] : e, i = arguments.length > 4 && arguments[4] !== void 0 ? arguments[4] : !1;
    if (Le.info("setNativeRange", t, e, s, n), t != null && (this.root.parentNode == null || t.parentNode == null || // @ts-expect-error Fix me later
    s.parentNode == null))
      return;
    const l = document.getSelection();
    if (l != null)
      if (t != null) {
        this.hasFocus() || this.root.focus({
          preventScroll: !0
        });
        const {
          native: o
        } = this.getNativeRange() || {};
        if (o == null || i || t !== o.startContainer || e !== o.startOffset || s !== o.endContainer || n !== o.endOffset) {
          t instanceof Element && t.tagName === "BR" && (e = Array.from(t.parentNode.childNodes).indexOf(t), t = t.parentNode), s instanceof Element && s.tagName === "BR" && (n = Array.from(s.parentNode.childNodes).indexOf(s), s = s.parentNode);
          const a = document.createRange();
          a.setStart(t, e), a.setEnd(s, n), l.removeAllRanges(), l.addRange(a);
        }
      } else
        l.removeAllRanges(), this.root.blur();
  }
  setRange(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1, s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : b.sources.API;
    if (typeof e == "string" && (s = e, e = !1), Le.info("setRange", t), t != null) {
      const n = this.rangeToNative(t);
      this.setNativeRange(...n, e);
    } else
      this.setNativeRange(null);
    this.update(s);
  }
  update() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : b.sources.USER;
    const e = this.lastRange, [s, n] = this.getRange();
    if (this.lastRange = s, this.lastNative = n, this.lastRange != null && (this.savedRange = this.lastRange), !cs(e, this.lastRange)) {
      if (!this.composing && n != null && n.native.collapsed && n.start.node !== this.cursor.textNode) {
        const l = this.cursor.restore();
        l && this.setNativeRange(l.startNode, l.startOffset, l.endNode, l.endOffset);
      }
      const i = [b.events.SELECTION_CHANGE, Lt(this.lastRange), Lt(e), t];
      this.emitter.emit(b.events.EDITOR_CHANGE, ...i), t !== b.sources.SILENT && this.emitter.emit(...i);
    }
  }
}
function Se(r, t) {
  try {
    t.parentNode;
  } catch {
    return !1;
  }
  return r.contains(t);
}
const hc = /^[ -~]*$/;
class fc {
  constructor(t) {
    this.scroll = t, this.delta = this.getDelta();
  }
  applyDelta(t) {
    this.scroll.update();
    let e = this.scroll.length();
    this.scroll.batchStart();
    const s = Xs(t), n = new v();
    return gc(s.ops.slice()).reduce((l, o) => {
      const a = P.Op.length(o);
      let c = o.attributes || {}, u = !1, h = !1;
      if (o.insert != null) {
        if (n.retain(a), typeof o.insert == "string") {
          const g = o.insert;
          h = !g.endsWith(`
`) && (e <= l || !!this.scroll.descendant(B, l)[0]), this.scroll.insertAt(l, g);
          const [E, y] = this.scroll.line(l);
          let x = ot({}, I(E));
          if (E instanceof L) {
            const [A] = E.descendant(S, y);
            A && (x = ot(x, I(A)));
          }
          c = P.AttributeMap.diff(x, c) || {};
        } else if (typeof o.insert == "object") {
          const g = Object.keys(o.insert)[0];
          if (g == null)
            return l;
          const E = this.scroll.query(g, N.INLINE) != null;
          if (E)
            (e <= l || this.scroll.descendant(B, l)[0]) && (h = !0);
          else if (l > 0) {
            const [y, x] = this.scroll.descendant(S, l - 1);
            y instanceof j ? y.value()[x] !== `
` && (u = !0) : y instanceof O && y.statics.scope === N.INLINE_BLOT && (u = !0);
          }
          if (this.scroll.insertAt(l, g, o.insert[g]), E) {
            const [y] = this.scroll.descendant(S, l);
            if (y) {
              const x = ot({}, I(y));
              c = P.AttributeMap.diff(x, c) || {};
            }
          }
        }
        e += a;
      } else if (n.push(o), o.retain !== null && typeof o.retain == "object") {
        const g = Object.keys(o.retain)[0];
        if (g == null)
          return l;
        this.scroll.updateEmbedAt(l, g, o.retain[g]);
      }
      Object.keys(c).forEach((g) => {
        this.scroll.formatAt(l, a, g, c[g]);
      });
      const d = u ? 1 : 0, m = h ? 1 : 0;
      return e += d + m, n.retain(d), n.delete(m), l + a + d + m;
    }, 0), n.reduce((l, o) => typeof o.delete == "number" ? (this.scroll.deleteAt(l, o.delete), l) : l + P.Op.length(o), 0), this.scroll.batchEnd(), this.scroll.optimize(), this.update(s);
  }
  deleteText(t, e) {
    return this.scroll.deleteAt(t, e), this.update(new v().retain(t).delete(e));
  }
  formatLine(t, e) {
    let s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : {};
    this.scroll.update(), Object.keys(s).forEach((i) => {
      this.scroll.lines(t, Math.max(e, 1)).forEach((l) => {
        l.format(i, s[i]);
      });
    }), this.scroll.optimize();
    const n = new v().retain(t).retain(e, Lt(s));
    return this.update(n);
  }
  formatText(t, e) {
    let s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : {};
    Object.keys(s).forEach((i) => {
      this.scroll.formatAt(t, e, i, s[i]);
    });
    const n = new v().retain(t).retain(e, Lt(s));
    return this.update(n);
  }
  getContents(t, e) {
    return this.delta.slice(t, t + e);
  }
  getDelta() {
    return this.scroll.lines().reduce((t, e) => t.concat(e.delta()), new v());
  }
  getFormat(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : 0, s = [], n = [];
    e === 0 ? this.scroll.path(t).forEach((o) => {
      const [a] = o;
      a instanceof L ? s.push(a) : a instanceof S && n.push(a);
    }) : (s = this.scroll.lines(t, e), n = this.scroll.descendants(S, t, e));
    const [i, l] = [s, n].map((o) => {
      const a = o.shift();
      if (a == null)
        return {};
      let c = I(a);
      for (; Object.keys(c).length > 0; ) {
        const u = o.shift();
        if (u == null)
          return c;
        c = dc(I(u), c);
      }
      return c;
    });
    return {
      ...i,
      ...l
    };
  }
  getHTML(t, e) {
    const [s, n] = this.scroll.line(t);
    if (s) {
      const i = s.length();
      return s.length() >= n + e && !(n === 0 && e === i) ? Gt(s, n, e, !0) : Gt(this.scroll, t, e, !0);
    }
    return "";
  }
  getText(t, e) {
    return this.getContents(t, e).filter((s) => typeof s.insert == "string").map((s) => s.insert).join("");
  }
  insertContents(t, e) {
    const s = Xs(e), n = new v().retain(t).concat(s);
    return this.scroll.insertContents(t, s), this.update(n);
  }
  insertEmbed(t, e, s) {
    return this.scroll.insertAt(t, e, s), this.update(new v().retain(t).insert({
      [e]: s
    }));
  }
  insertText(t, e) {
    let s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : {};
    return e = e.replace(/\r\n/g, `
`).replace(/\r/g, `
`), this.scroll.insertAt(t, e), Object.keys(s).forEach((n) => {
      this.scroll.formatAt(t, e.length, n, s[n]);
    }), this.update(new v().retain(t).insert(e, Lt(s)));
  }
  isBlank() {
    if (this.scroll.children.length === 0)
      return !0;
    if (this.scroll.children.length > 1)
      return !1;
    const t = this.scroll.children.head;
    if ((t == null ? void 0 : t.statics.blotName) !== L.blotName)
      return !1;
    const e = t;
    return e.children.length > 1 ? !1 : e.children.head instanceof H;
  }
  removeFormat(t, e) {
    const s = this.getText(t, e), [n, i] = this.scroll.line(t + e);
    let l = 0, o = new v();
    n != null && (l = n.length() - i, o = n.delta().slice(i, i + l - 1).insert(`
`));
    const c = this.getContents(t, e + l).diff(new v().insert(s).concat(o)), u = new v().retain(t).concat(c);
    return this.applyDelta(u);
  }
  update(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : [], s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : void 0;
    const n = this.delta;
    if (e.length === 1 && e[0].type === "characterData" && // @ts-expect-error Fix me later
    e[0].target.data.match(hc) && this.scroll.find(e[0].target)) {
      const i = this.scroll.find(e[0].target), l = I(i), o = i.offset(this.scroll), a = e[0].oldValue.replace(It.CONTENTS, ""), c = new v().insert(a), u = new v().insert(i.value()), h = s && {
        oldRange: Ys(s.oldRange, -o),
        newRange: Ys(s.newRange, -o)
      };
      t = new v().retain(o).concat(c.diff(u, h)).reduce((m, g) => g.insert ? m.insert(g.insert, l) : m.push(g), new v()), this.delta = n.compose(t);
    } else
      this.delta = this.getDelta(), (!t || !cs(n.compose(t), this.delta)) && (t = n.diff(this.delta, s));
    return t;
  }
}
function Tt(r, t, e) {
  if (r.length === 0) {
    const [m] = Ce(e.pop());
    return t <= 0 ? `</li></${m}>` : `</li></${m}>${Tt([], t - 1, e)}`;
  }
  const [{
    child: s,
    offset: n,
    length: i,
    indent: l,
    type: o
  }, ...a] = r, [c, u] = Ce(o);
  if (l > t)
    return e.push(o), l === t + 1 ? `<${c}><li${u}>${Gt(s, n, i)}${Tt(a, l, e)}` : `<${c}><li>${Tt(r, t + 1, e)}`;
  const h = e[e.length - 1];
  if (l === t && o === h)
    return `</li><li${u}>${Gt(s, n, i)}${Tt(a, l, e)}`;
  const [d] = Ce(e.pop());
  return `</li></${d}>${Tt(r, t - 1, e)}`;
}
function Gt(r, t, e) {
  let s = arguments.length > 3 && arguments[3] !== void 0 ? arguments[3] : !1;
  if ("html" in r && typeof r.html == "function")
    return r.html(t, e);
  if (r instanceof j)
    return ve(r.value().slice(t, t + e));
  if (r instanceof U) {
    if (r.statics.blotName === "list-container") {
      const c = [];
      return r.children.forEachAt(t, e, (u, h, d) => {
        const m = "formats" in u && typeof u.formats == "function" ? u.formats() : {};
        c.push({
          child: u,
          offset: h,
          length: d,
          indent: m.indent || 0,
          type: m.list
        });
      }), Tt(c, -1, []);
    }
    const n = [];
    if (r.children.forEachAt(t, e, (c, u, h) => {
      n.push(Gt(c, u, h));
    }), s || r.statics.blotName === "list")
      return n.join("");
    const {
      outerHTML: i,
      innerHTML: l
    } = r.domNode, [o, a] = i.split(`>${l}<`);
    return o === "<table" ? `<table style="border: 1px solid #000;">${n.join("")}<${a}` : `${o}>${n.join("")}<${a}`;
  }
  return r.domNode instanceof Element ? r.domNode.outerHTML : "";
}
function dc(r, t) {
  return Object.keys(t).reduce((e, s) => {
    if (r[s] == null)
      return e;
    const n = t[s];
    return n === r[s] ? e[s] = n : Array.isArray(n) ? n.indexOf(r[s]) < 0 ? e[s] = n.concat([r[s]]) : e[s] = n : e[s] = [n, r[s]], e;
  }, {});
}
function Ce(r) {
  const t = r === "ordered" ? "ol" : "ul";
  switch (r) {
    case "checked":
      return [t, ' data-list="checked"'];
    case "unchecked":
      return [t, ' data-list="unchecked"'];
    default:
      return [t, ""];
  }
}
function Xs(r) {
  return r.reduce((t, e) => {
    if (typeof e.insert == "string") {
      const s = e.insert.replace(/\r\n/g, `
`).replace(/\r/g, `
`);
      return t.insert(s, e.attributes);
    }
    return t.push(e);
  }, new v());
}
function Ys(r, t) {
  let {
    index: e,
    length: s
  } = r;
  return new dt(e + t, s);
}
function gc(r) {
  const t = [];
  return r.forEach((e) => {
    typeof e.insert == "string" ? e.insert.split(`
`).forEach((n, i) => {
      i && t.push({
        insert: `
`,
        attributes: e.attributes
      }), n && t.push({
        insert: n,
        attributes: e.attributes
      });
    }) : t.push(e);
  }), t;
}
class z {
  constructor(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {};
    this.quill = t, this.options = e;
  }
}
p(z, "DEFAULTS", {});
const se = "\uFEFF";
class fs extends O {
  constructor(t, e) {
    super(t, e), this.contentNode = document.createElement("span"), this.contentNode.setAttribute("contenteditable", "false"), Array.from(this.domNode.childNodes).forEach((s) => {
      this.contentNode.appendChild(s);
    }), this.leftGuard = document.createTextNode(se), this.rightGuard = document.createTextNode(se), this.domNode.appendChild(this.leftGuard), this.domNode.appendChild(this.contentNode), this.domNode.appendChild(this.rightGuard);
  }
  index(t, e) {
    return t === this.leftGuard ? 0 : t === this.rightGuard ? 1 : super.index(t, e);
  }
  restore(t) {
    let e = null, s;
    const n = t.data.split(se).join("");
    if (t === this.leftGuard)
      if (this.prev instanceof j) {
        const i = this.prev.length();
        this.prev.insertAt(i, n), e = {
          startNode: this.prev.domNode,
          startOffset: i + n.length
        };
      } else
        s = document.createTextNode(n), this.parent.insertBefore(this.scroll.create(s), this), e = {
          startNode: s,
          startOffset: n.length
        };
    else
      t === this.rightGuard && (this.next instanceof j ? (this.next.insertAt(0, n), e = {
        startNode: this.next.domNode,
        startOffset: n.length
      }) : (s = document.createTextNode(n), this.parent.insertBefore(this.scroll.create(s), this.next), e = {
        startNode: s,
        startOffset: n.length
      }));
    return t.data = se, e;
  }
  update(t, e) {
    t.forEach((s) => {
      if (s.type === "characterData" && (s.target === this.leftGuard || s.target === this.rightGuard)) {
        const n = this.restore(s.target);
        n && (e.range = n);
      }
    });
  }
}
class pc {
  constructor(t, e) {
    p(this, "isComposing", !1);
    this.scroll = t, this.emitter = e, this.setupListeners();
  }
  setupListeners() {
    this.scroll.domNode.addEventListener("compositionstart", (t) => {
      this.isComposing || this.handleCompositionStart(t);
    }), this.scroll.domNode.addEventListener("compositionend", (t) => {
      this.isComposing && queueMicrotask(() => {
        this.handleCompositionEnd(t);
      });
    });
  }
  handleCompositionStart(t) {
    const e = t.target instanceof Node ? this.scroll.find(t.target, !0) : null;
    e && !(e instanceof fs) && (this.emitter.emit(b.events.COMPOSITION_BEFORE_START, t), this.scroll.batchStart(), this.emitter.emit(b.events.COMPOSITION_START, t), this.isComposing = !0);
  }
  handleCompositionEnd(t) {
    this.emitter.emit(b.events.COMPOSITION_BEFORE_END, t), this.scroll.batchEnd(), this.emitter.emit(b.events.COMPOSITION_END, t), this.isComposing = !1;
  }
}
const jt = class jt {
  constructor(t, e) {
    p(this, "modules", {});
    this.quill = t, this.options = e;
  }
  init() {
    Object.keys(this.options.modules).forEach((t) => {
      this.modules[t] == null && this.addModule(t);
    });
  }
  addModule(t) {
    const e = this.quill.constructor.import(`modules/${t}`);
    return this.modules[t] = new e(this.quill, this.options.modules[t] || {}), this.modules[t];
  }
};
p(jt, "DEFAULTS", {
  modules: {}
}), p(jt, "themes", {
  default: jt
});
let Rt = jt;
const mc = (r) => r.parentElement || r.getRootNode().host || null, bc = (r) => {
  const t = r.getBoundingClientRect(), e = "offsetWidth" in r && Math.abs(t.width) / r.offsetWidth || 1, s = "offsetHeight" in r && Math.abs(t.height) / r.offsetHeight || 1;
  return {
    top: t.top,
    right: t.left + r.clientWidth * e,
    bottom: t.top + r.clientHeight * s,
    left: t.left
  };
}, re = (r) => {
  const t = parseInt(r, 10);
  return Number.isNaN(t) ? 0 : t;
}, Js = (r, t, e, s, n, i) => r < e && t > s ? 0 : r < e ? -(e - r + n) : t > s ? t - r > s - e ? r + n - e : t - s + i : 0, yc = (r, t) => {
  var i, l, o;
  const e = r.ownerDocument;
  let s = t, n = r;
  for (; n; ) {
    const a = n === e.body, c = a ? {
      top: 0,
      right: ((i = window.visualViewport) == null ? void 0 : i.width) ?? e.documentElement.clientWidth,
      bottom: ((l = window.visualViewport) == null ? void 0 : l.height) ?? e.documentElement.clientHeight,
      left: 0
    } : bc(n), u = getComputedStyle(n), h = Js(s.left, s.right, c.left, c.right, re(u.scrollPaddingLeft), re(u.scrollPaddingRight)), d = Js(s.top, s.bottom, c.top, c.bottom, re(u.scrollPaddingTop), re(u.scrollPaddingBottom));
    if (h || d)
      if (a)
        (o = e.defaultView) == null || o.scrollBy(h, d);
      else {
        const {
          scrollLeft: m,
          scrollTop: g
        } = n;
        d && (n.scrollTop += d), h && (n.scrollLeft += h);
        const E = n.scrollLeft - m, y = n.scrollTop - g;
        s = {
          left: s.left - E,
          top: s.top - y,
          right: s.right - E,
          bottom: s.bottom - y
        };
      }
    n = a || u.position === "fixed" ? null : mc(n);
  }
}, vc = 100, Nc = ["block", "break", "cursor", "inline", "scroll", "text"], Ec = (r, t, e) => {
  const s = new kt();
  return Nc.forEach((n) => {
    const i = t.query(n);
    i && s.register(i);
  }), r.forEach((n) => {
    let i = t.query(n);
    i || e.error(`Cannot register "${n}" specified in "formats" config. Are you sure it was registered?`);
    let l = 0;
    for (; i; )
      if (s.register(i), i = "blotName" in i ? i.requiredContainer ?? null : null, l += 1, l > vc) {
        e.error(`Cycle detected in registering blot requiredContainer: "${n}"`);
        break;
      }
  }), s;
}, Ct = rt("quill"), ne = new kt();
U.uiClass = "ql-ui";
const M = class M {
  static debug(t) {
    t === !0 && (t = "log"), rt.level(t);
  }
  static find(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1;
    return Ke.get(t) || ne.find(t, e);
  }
  static import(t) {
    return this.imports[t] == null && Ct.error(`Cannot import ${t}. Are you sure it was registered?`), this.imports[t];
  }
  static register() {
    if (typeof (arguments.length <= 0 ? void 0 : arguments[0]) != "string") {
      const t = arguments.length <= 0 ? void 0 : arguments[0], e = !!(!(arguments.length <= 1) && arguments[1]), s = "attrName" in t ? t.attrName : t.blotName;
      typeof s == "string" ? this.register(`formats/${s}`, t, e) : Object.keys(t).forEach((n) => {
        this.register(n, t[n], e);
      });
    } else {
      const t = arguments.length <= 0 ? void 0 : arguments[0], e = arguments.length <= 1 ? void 0 : arguments[1], s = !!(!(arguments.length <= 2) && arguments[2]);
      this.imports[t] != null && !s && Ct.warn(`Overwriting ${t} with`, e), this.imports[t] = e, (t.startsWith("blots/") || t.startsWith("formats/")) && e && typeof e != "boolean" && e.blotName !== "abstract" && ne.register(e), typeof e.register == "function" && e.register(ne);
    }
  }
  constructor(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {};
    if (this.options = xc(t, e), this.container = this.options.container, this.container == null) {
      Ct.error("Invalid Quill container", t);
      return;
    }
    this.options.debug && M.debug(this.options.debug);
    const s = this.container.innerHTML.trim();
    this.container.classList.add("ql-container"), this.container.innerHTML = "", Ke.set(this.container, this), this.root = this.addContainer("ql-editor"), this.root.classList.add("ql-blank"), this.emitter = new b();
    const n = hs.blotName, i = this.options.registry.query(n);
    if (!i || !("blotName" in i))
      throw new Error(`Cannot initialize Quill without "${n}" blot`);
    if (this.scroll = new i(this.options.registry, this.root, {
      emitter: this.emitter
    }), this.editor = new fc(this.scroll), this.selection = new uc(this.scroll, this.emitter), this.composition = new pc(this.scroll, this.emitter), this.theme = new this.options.theme(this, this.options), this.keyboard = this.theme.addModule("keyboard"), this.clipboard = this.theme.addModule("clipboard"), this.history = this.theme.addModule("history"), this.uploader = this.theme.addModule("uploader"), this.theme.addModule("input"), this.theme.addModule("uiNode"), this.theme.init(), this.emitter.on(b.events.EDITOR_CHANGE, (l) => {
      l === b.events.TEXT_CHANGE && this.root.classList.toggle("ql-blank", this.editor.isBlank());
    }), this.emitter.on(b.events.SCROLL_UPDATE, (l, o) => {
      const a = this.selection.lastRange, [c] = this.selection.getRange(), u = a && c ? {
        oldRange: a,
        newRange: c
      } : void 0;
      _.call(this, () => this.editor.update(null, o, u), l);
    }), this.emitter.on(b.events.SCROLL_EMBED_UPDATE, (l, o) => {
      const a = this.selection.lastRange, [c] = this.selection.getRange(), u = a && c ? {
        oldRange: a,
        newRange: c
      } : void 0;
      _.call(this, () => {
        const h = new v().retain(l.offset(this)).retain({
          [l.statics.blotName]: o
        });
        return this.editor.update(h, [], u);
      }, M.sources.USER);
    }), s) {
      const l = this.clipboard.convert({
        html: `${s}<p><br></p>`,
        text: `
`
      });
      this.setContents(l);
    }
    this.history.clear(), this.options.placeholder && this.root.setAttribute("data-placeholder", this.options.placeholder), this.options.readOnly && this.disable(), this.allowReadOnlyEdits = !1;
  }
  addContainer(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : null;
    if (typeof t == "string") {
      const s = t;
      t = document.createElement("div"), t.classList.add(s);
    }
    return this.container.insertBefore(t, e), t;
  }
  blur() {
    this.selection.setRange(null);
  }
  deleteText(t, e, s) {
    return [t, e, , s] = J(t, e, s), _.call(this, () => this.editor.deleteText(t, e), s, t, -1 * e);
  }
  disable() {
    this.enable(!1);
  }
  editReadOnly(t) {
    this.allowReadOnlyEdits = !0;
    const e = t();
    return this.allowReadOnlyEdits = !1, e;
  }
  enable() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : !0;
    this.scroll.enable(t), this.container.classList.toggle("ql-disabled", !t);
  }
  focus() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : {};
    this.selection.focus(), t.preventScroll || this.scrollSelectionIntoView();
  }
  format(t, e) {
    let s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : b.sources.API;
    return _.call(this, () => {
      const n = this.getSelection(!0);
      let i = new v();
      if (n == null)
        return i;
      if (this.scroll.query(t, N.BLOCK))
        i = this.editor.formatLine(n.index, n.length, {
          [t]: e
        });
      else {
        if (n.length === 0)
          return this.selection.format(t, e), i;
        i = this.editor.formatText(n.index, n.length, {
          [t]: e
        });
      }
      return this.setSelection(n, b.sources.SILENT), i;
    }, s);
  }
  formatLine(t, e, s, n, i) {
    let l;
    return [t, e, l, i] = J(
      t,
      e,
      // @ts-expect-error
      s,
      n,
      i
    ), _.call(this, () => this.editor.formatLine(t, e, l), i, t, 0);
  }
  formatText(t, e, s, n, i) {
    let l;
    return [t, e, l, i] = J(
      // @ts-expect-error
      t,
      e,
      s,
      n,
      i
    ), _.call(this, () => this.editor.formatText(t, e, l), i, t, 0);
  }
  getBounds(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : 0, s = null;
    if (typeof t == "number" ? s = this.selection.getBounds(t, e) : s = this.selection.getBounds(t.index, t.length), !s)
      return null;
    const n = this.container.getBoundingClientRect();
    return {
      bottom: s.bottom - n.top,
      height: s.height,
      left: s.left - n.left,
      right: s.right - n.left,
      top: s.top - n.top,
      width: s.width
    };
  }
  getContents() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : 0, e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : this.getLength() - t;
    return [t, e] = J(t, e), this.editor.getContents(t, e);
  }
  getFormat() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : this.getSelection(!0), e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : 0;
    return typeof t == "number" ? this.editor.getFormat(t, e) : this.editor.getFormat(t.index, t.length);
  }
  getIndex(t) {
    return t.offset(this.scroll);
  }
  getLength() {
    return this.scroll.length();
  }
  getLeaf(t) {
    return this.scroll.leaf(t);
  }
  getLine(t) {
    return this.scroll.line(t);
  }
  getLines() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : 0, e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : Number.MAX_VALUE;
    return typeof t != "number" ? this.scroll.lines(t.index, t.length) : this.scroll.lines(t, e);
  }
  getModule(t) {
    return this.theme.modules[t];
  }
  getSelection() {
    return (arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : !1) && this.focus(), this.update(), this.selection.getRange()[0];
  }
  getSemanticHTML() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : 0, e = arguments.length > 1 ? arguments[1] : void 0;
    return typeof t == "number" && (e = e ?? this.getLength() - t), [t, e] = J(t, e), this.editor.getHTML(t, e);
  }
  getText() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : 0, e = arguments.length > 1 ? arguments[1] : void 0;
    return typeof t == "number" && (e = e ?? this.getLength() - t), [t, e] = J(t, e), this.editor.getText(t, e);
  }
  hasFocus() {
    return this.selection.hasFocus();
  }
  insertEmbed(t, e, s) {
    let n = arguments.length > 3 && arguments[3] !== void 0 ? arguments[3] : M.sources.API;
    return _.call(this, () => this.editor.insertEmbed(t, e, s), n, t);
  }
  insertText(t, e, s, n, i) {
    let l;
    return [t, , l, i] = J(t, 0, s, n, i), _.call(this, () => this.editor.insertText(t, e, l), i, t, e.length);
  }
  isEnabled() {
    return this.scroll.isEnabled();
  }
  off() {
    return this.emitter.off(...arguments);
  }
  on() {
    return this.emitter.on(...arguments);
  }
  once() {
    return this.emitter.once(...arguments);
  }
  removeFormat(t, e, s) {
    return [t, e, , s] = J(t, e, s), _.call(this, () => this.editor.removeFormat(t, e), s, t);
  }
  scrollRectIntoView(t) {
    yc(this.root, t);
  }
  /**
   * @deprecated Use Quill#scrollSelectionIntoView() instead.
   */
  scrollIntoView() {
    console.warn("Quill#scrollIntoView() has been deprecated and will be removed in the near future. Please use Quill#scrollSelectionIntoView() instead."), this.scrollSelectionIntoView();
  }
  /**
   * Scroll the current selection into the visible area.
   * If the selection is already visible, no scrolling will occur.
   */
  scrollSelectionIntoView() {
    const t = this.selection.lastRange, e = t && this.selection.getBounds(t.index, t.length);
    e && this.scrollRectIntoView(e);
  }
  setContents(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : b.sources.API;
    return _.call(this, () => {
      t = new v(t);
      const s = this.getLength(), n = this.editor.deleteText(0, s), i = this.editor.insertContents(0, t), l = this.editor.deleteText(this.getLength() - 1, 1);
      return n.compose(i).compose(l);
    }, e);
  }
  setSelection(t, e, s) {
    t == null ? this.selection.setRange(null, e || M.sources.API) : ([t, e, , s] = J(t, e, s), this.selection.setRange(new dt(Math.max(0, t), e), s), s !== b.sources.SILENT && this.scrollSelectionIntoView());
  }
  setText(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : b.sources.API;
    const s = new v().insert(t);
    return this.setContents(s, e);
  }
  update() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : b.sources.USER;
    const e = this.scroll.update(t);
    return this.selection.update(t), e;
  }
  updateContents(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : b.sources.API;
    return _.call(this, () => (t = new v(t), this.editor.applyDelta(t)), e, !0);
  }
};
p(M, "DEFAULTS", {
  bounds: null,
  modules: {
    clipboard: !0,
    keyboard: !0,
    history: !0,
    uploader: !0
  },
  placeholder: "",
  readOnly: !1,
  registry: ne,
  theme: "default"
}), p(M, "events", b.events), p(M, "sources", b.sources), p(M, "version", "2.0.2"), p(M, "imports", {
  delta: v,
  parchment: lc,
  "core/module": z,
  "core/theme": Rt
});
let f = M;
function Qs(r) {
  return typeof r == "string" ? document.querySelector(r) : r;
}
function Oe(r) {
  return Object.entries(r ?? {}).reduce((t, e) => {
    let [s, n] = e;
    return {
      ...t,
      [s]: n === !0 ? {} : n
    };
  }, {});
}
function tr(r) {
  return Object.fromEntries(Object.entries(r).filter((t) => t[1] !== void 0));
}
function xc(r, t) {
  const e = Qs(r);
  if (!e)
    throw new Error("Invalid Quill container");
  const n = !t.theme || t.theme === f.DEFAULTS.theme ? Rt : f.import(`themes/${t.theme}`);
  if (!n)
    throw new Error(`Invalid theme ${t.theme}. Did you register it?`);
  const {
    modules: i,
    ...l
  } = f.DEFAULTS, {
    modules: o,
    ...a
  } = n.DEFAULTS;
  let c = Oe(t.modules);
  c != null && c.toolbar && c.toolbar.constructor !== Object && (c = {
    ...c,
    toolbar: {
      container: c.toolbar
    }
  });
  const u = ot({}, Oe(i), Oe(o), c), h = {
    ...l,
    ...tr(a),
    ...tr(t)
  };
  let d = t.registry;
  return d ? t.formats && Ct.warn('Ignoring "formats" option because "registry" is specified') : d = t.formats ? Ec(t.formats, h.registry, Ct) : h.registry, {
    ...h,
    registry: d,
    container: e,
    theme: n,
    modules: Object.entries(u).reduce((m, g) => {
      let [E, y] = g;
      if (!y)
        return m;
      const x = f.import(`modules/${E}`);
      return x == null ? (Ct.error(`Cannot load ${E} module. Are you sure you registered it?`), m) : {
        ...m,
        // @ts-expect-error
        [E]: ot({}, x.DEFAULTS || {}, y)
      };
    }, {}),
    bounds: Qs(h.bounds)
  };
}
function _(r, t, e, s) {
  if (!this.isEnabled() && t === b.sources.USER && !this.allowReadOnlyEdits)
    return new v();
  let n = e == null ? null : this.getSelection();
  const i = this.editor.delta, l = r();
  if (n != null && (e === !0 && (e = n.index), s == null ? n = er(n, l, t) : s !== 0 && (n = er(n, e, s, t)), this.setSelection(n, b.sources.SILENT)), l.length() > 0) {
    const o = [b.events.TEXT_CHANGE, l, i, t];
    this.emitter.emit(b.events.EDITOR_CHANGE, ...o), t !== b.sources.SILENT && this.emitter.emit(...o);
  }
  return l;
}
function J(r, t, e, s, n) {
  let i = {};
  return typeof r.index == "number" && typeof r.length == "number" ? typeof t != "number" ? (n = s, s = e, e = t, t = r.length, r = r.index) : (t = r.length, r = r.index) : typeof t != "number" && (n = s, s = e, e = t, t = 0), typeof e == "object" ? (i = e, n = s) : typeof e == "string" && (s != null ? i[e] = s : n = e), n = n || b.sources.API, [r, t, i, n];
}
function er(r, t, e, s) {
  const n = typeof e == "number" ? e : 0;
  if (r == null)
    return null;
  let i, l;
  return t && typeof t.transformPosition == "function" ? [i, l] = [r.index, r.index + r.length].map((o) => (
    // @ts-expect-error -- TODO: add a better type guard around `index`
    t.transformPosition(o, s !== b.sources.USER)
  )) : [i, l] = [r.index, r.index + r.length].map((o) => o < t || o === t && s === b.sources.USER ? o : n >= 0 ? o + n : Math.max(t, o + n)), new dt(i, l - i);
}
class bt extends ye {
}
function sr(r) {
  return r instanceof L || r instanceof B;
}
function rr(r) {
  return typeof r.updateContent == "function";
}
class qt extends hs {
  constructor(t, e, s) {
    let {
      emitter: n
    } = s;
    super(t, e), this.emitter = n, this.batch = !1, this.optimize(), this.enable(), this.domNode.addEventListener("dragstart", (i) => this.handleDragStart(i));
  }
  batchStart() {
    Array.isArray(this.batch) || (this.batch = []);
  }
  batchEnd() {
    if (!this.batch)
      return;
    const t = this.batch;
    this.batch = !1, this.update(t);
  }
  emitMount(t) {
    this.emitter.emit(b.events.SCROLL_BLOT_MOUNT, t);
  }
  emitUnmount(t) {
    this.emitter.emit(b.events.SCROLL_BLOT_UNMOUNT, t);
  }
  emitEmbedUpdate(t, e) {
    this.emitter.emit(b.events.SCROLL_EMBED_UPDATE, t, e);
  }
  deleteAt(t, e) {
    const [s, n] = this.line(t), [i] = this.line(t + e);
    if (super.deleteAt(t, e), i != null && s !== i && n > 0) {
      if (s instanceof B || i instanceof B) {
        this.optimize();
        return;
      }
      const l = i.children.head instanceof H ? null : i.children.head;
      s.moveChildren(i, l), s.remove();
    }
    this.optimize();
  }
  enable() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : !0;
    this.domNode.setAttribute("contenteditable", t ? "true" : "false");
  }
  formatAt(t, e, s, n) {
    super.formatAt(t, e, s, n), this.optimize();
  }
  insertAt(t, e, s) {
    if (t >= this.length())
      if (s == null || this.scroll.query(e, N.BLOCK) == null) {
        const n = this.scroll.create(this.statics.defaultChild.blotName);
        this.appendChild(n), s == null && e.endsWith(`
`) ? n.insertAt(0, e.slice(0, -1), s) : n.insertAt(0, e, s);
      } else {
        const n = this.scroll.create(e, s);
        this.appendChild(n);
      }
    else
      super.insertAt(t, e, s);
    this.optimize();
  }
  insertBefore(t, e) {
    if (t.statics.scope === N.INLINE_BLOT) {
      const s = this.scroll.create(this.statics.defaultChild.blotName);
      s.appendChild(t), super.insertBefore(s, e);
    } else
      super.insertBefore(t, e);
  }
  insertContents(t, e) {
    const s = this.deltaToRenderBlocks(e.concat(new v().insert(`
`))), n = s.pop();
    if (n == null)
      return;
    this.batchStart();
    const i = s.shift();
    if (i) {
      const a = i.type === "block" && (i.delta.length() === 0 || !this.descendant(B, t)[0] && t < this.length()), c = i.type === "block" ? i.delta : new v().insert({
        [i.key]: i.value
      });
      ke(this, t, c);
      const u = i.type === "block" ? 1 : 0, h = t + c.length() + u;
      a && this.insertAt(h - 1, `
`);
      const d = I(this.line(t)[0]), m = P.AttributeMap.diff(d, i.attributes) || {};
      Object.keys(m).forEach((g) => {
        this.formatAt(h - 1, 1, g, m[g]);
      }), t = h;
    }
    let [l, o] = this.children.find(t);
    if (s.length && (l && (l = l.split(o), o = 0), s.forEach((a) => {
      if (a.type === "block") {
        const c = this.createBlock(a.attributes, l || void 0);
        ke(c, 0, a.delta);
      } else {
        const c = this.create(a.key, a.value);
        this.insertBefore(c, l || void 0), Object.keys(a.attributes).forEach((u) => {
          c.format(u, a.attributes[u]);
        });
      }
    })), n.type === "block" && n.delta.length()) {
      const a = l ? l.offset(l.scroll) + o : this.length();
      ke(this, a, n.delta);
    }
    this.batchEnd(), this.optimize();
  }
  isEnabled() {
    return this.domNode.getAttribute("contenteditable") === "true";
  }
  leaf(t) {
    const e = this.path(t).pop();
    if (!e)
      return [null, -1];
    const [s, n] = e;
    return s instanceof S ? [s, n] : [null, -1];
  }
  line(t) {
    return t === this.length() ? this.line(t - 1) : this.descendant(sr, t);
  }
  lines() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : 0, e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : Number.MAX_VALUE;
    const s = (n, i, l) => {
      let o = [], a = l;
      return n.children.forEachAt(i, l, (c, u, h) => {
        sr(c) ? o.push(c) : c instanceof ye && (o = o.concat(s(c, u, a))), a -= h;
      }), o;
    };
    return s(this, t, e);
  }
  optimize() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : [], e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {};
    this.batch || (super.optimize(t, e), t.length > 0 && this.emitter.emit(b.events.SCROLL_OPTIMIZE, t, e));
  }
  path(t) {
    return super.path(t).slice(1);
  }
  remove() {
  }
  update(t) {
    if (this.batch) {
      Array.isArray(t) && (this.batch = this.batch.concat(t));
      return;
    }
    let e = b.sources.USER;
    typeof t == "string" && (e = t), Array.isArray(t) || (t = this.observer.takeRecords()), t = t.filter((s) => {
      let {
        target: n
      } = s;
      const i = this.find(n, !0);
      return i && !rr(i);
    }), t.length > 0 && this.emitter.emit(b.events.SCROLL_BEFORE_UPDATE, e, t), super.update(t.concat([])), t.length > 0 && this.emitter.emit(b.events.SCROLL_UPDATE, e, t);
  }
  updateEmbedAt(t, e, s) {
    const [n] = this.descendant((i) => i instanceof B, t);
    n && n.statics.blotName === e && rr(n) && n.updateContent(s);
  }
  handleDragStart(t) {
    t.preventDefault();
  }
  deltaToRenderBlocks(t) {
    const e = [];
    let s = new v();
    return t.forEach((n) => {
      const i = n == null ? void 0 : n.insert;
      if (i)
        if (typeof i == "string") {
          const l = i.split(`
`);
          l.slice(0, -1).forEach((a) => {
            s.insert(a, n.attributes), e.push({
              type: "block",
              delta: s,
              attributes: n.attributes ?? {}
            }), s = new v();
          });
          const o = l[l.length - 1];
          o && s.insert(o, n.attributes);
        } else {
          const l = Object.keys(i)[0];
          if (!l)
            return;
          this.query(l, N.INLINE) ? s.push(n) : (s.length() && e.push({
            type: "block",
            delta: s,
            attributes: {}
          }), s = new v(), e.push({
            type: "blockEmbed",
            key: l,
            value: i[l],
            attributes: n.attributes ?? {}
          }));
        }
    }), s.length() && e.push({
      type: "block",
      delta: s,
      attributes: {}
    }), e;
  }
  createBlock(t, e) {
    let s;
    const n = {};
    Object.entries(t).forEach((o) => {
      let [a, c] = o;
      this.query(a, N.BLOCK & N.BLOT) != null ? s = a : n[a] = c;
    });
    const i = this.create(s || this.statics.defaultChild.blotName, s ? t[s] : void 0);
    this.insertBefore(i, e || void 0);
    const l = i.length();
    return Object.entries(n).forEach((o) => {
      let [a, c] = o;
      i.formatAt(0, l, a, c);
    }), i;
  }
}
p(qt, "blotName", "scroll"), p(qt, "className", "ql-editor"), p(qt, "tagName", "DIV"), p(qt, "defaultChild", L), p(qt, "allowedChildren", [L, B, bt]);
function ke(r, t, e) {
  e.reduce((s, n) => {
    const i = P.Op.length(n);
    let l = n.attributes || {};
    if (n.insert != null) {
      if (typeof n.insert == "string") {
        const o = n.insert;
        r.insertAt(s, o);
        const [a] = r.descendant(S, s), c = I(a);
        l = P.AttributeMap.diff(c, l) || {};
      } else if (typeof n.insert == "object") {
        const o = Object.keys(n.insert)[0];
        if (o == null)
          return s;
        if (r.insertAt(s, o, n.insert[o]), r.scroll.query(o, N.INLINE) != null) {
          const [c] = r.descendant(S, s), u = I(c);
          l = P.AttributeMap.diff(u, l) || {};
        }
      }
    }
    return Object.keys(l).forEach((o) => {
      r.formatAt(s, i, o, l[o]);
    }), s + i;
  }, t);
}
const ds = {
  scope: N.BLOCK,
  whitelist: ["right", "center", "justify"]
}, Ac = new W("align", "align", ds), Xr = new F("align", "ql-align", ds), Yr = new ut("align", "text-align", ds);
class Jr extends ut {
  value(t) {
    let e = super.value(t);
    return e.startsWith("rgb(") ? (e = e.replace(/^[^\d]+/, "").replace(/[^\d]+$/, ""), `#${e.split(",").map((n) => `00${parseInt(n, 10).toString(16)}`.slice(-2)).join("")}`) : e;
  }
}
const wc = new F("color", "ql-color", {
  scope: N.INLINE
}), gs = new Jr("color", "color", {
  scope: N.INLINE
}), Tc = new F("background", "ql-bg", {
  scope: N.INLINE
}), ps = new Jr("background", "background-color", {
  scope: N.INLINE
});
class yt extends bt {
  static create(t) {
    const e = super.create(t);
    return e.setAttribute("spellcheck", "false"), e;
  }
  code(t, e) {
    return this.children.map((s) => s.length() <= 1 ? "" : s.domNode.innerText).join(`
`).slice(t, t + e);
  }
  html(t, e) {
    return `<pre>
${ve(this.code(t, e))}
</pre>`;
  }
}
class C extends L {
  static register() {
    f.register(yt);
  }
}
p(C, "TAB", "  ");
class ms extends X {
}
ms.blotName = "code";
ms.tagName = "CODE";
C.blotName = "code-block";
C.className = "ql-code-block";
C.tagName = "DIV";
yt.blotName = "code-block-container";
yt.className = "ql-code-block-container";
yt.tagName = "DIV";
yt.allowedChildren = [C];
C.allowedChildren = [j, H, It];
C.requiredContainer = yt;
const bs = {
  scope: N.BLOCK,
  whitelist: ["rtl"]
}, Qr = new W("direction", "dir", bs), tn = new F("direction", "ql-direction", bs), en = new ut("direction", "direction", bs), sn = {
  scope: N.INLINE,
  whitelist: ["serif", "monospace"]
}, rn = new F("font", "ql-font", sn);
class qc extends ut {
  value(t) {
    return super.value(t).replace(/["']/g, "");
  }
}
const nn = new qc("font", "font-family", sn), ln = new F("size", "ql-size", {
  scope: N.INLINE,
  whitelist: ["small", "large", "huge"]
}), on = new ut("size", "font-size", {
  scope: N.INLINE,
  whitelist: ["10px", "18px", "32px"]
}), Lc = rt("quill:keyboard"), Sc = /Mac/i.test(navigator.platform) ? "metaKey" : "ctrlKey";
class Ne extends z {
  static match(t, e) {
    return ["altKey", "ctrlKey", "metaKey", "shiftKey"].some((s) => !!e[s] !== t[s] && e[s] !== null) ? !1 : e.key === t.key || e.key === t.which;
  }
  constructor(t, e) {
    super(t, e), this.bindings = {}, Object.keys(this.options.bindings).forEach((s) => {
      this.options.bindings[s] && this.addBinding(this.options.bindings[s]);
    }), this.addBinding({
      key: "Enter",
      shiftKey: null
    }, this.handleEnter), this.addBinding({
      key: "Enter",
      metaKey: null,
      ctrlKey: null,
      altKey: null
    }, () => {
    }), /Firefox/i.test(navigator.userAgent) ? (this.addBinding({
      key: "Backspace"
    }, {
      collapsed: !0
    }, this.handleBackspace), this.addBinding({
      key: "Delete"
    }, {
      collapsed: !0
    }, this.handleDelete)) : (this.addBinding({
      key: "Backspace"
    }, {
      collapsed: !0,
      prefix: /^.?$/
    }, this.handleBackspace), this.addBinding({
      key: "Delete"
    }, {
      collapsed: !0,
      suffix: /^.?$/
    }, this.handleDelete)), this.addBinding({
      key: "Backspace"
    }, {
      collapsed: !1
    }, this.handleDeleteRange), this.addBinding({
      key: "Delete"
    }, {
      collapsed: !1
    }, this.handleDeleteRange), this.addBinding({
      key: "Backspace",
      altKey: null,
      ctrlKey: null,
      metaKey: null,
      shiftKey: null
    }, {
      collapsed: !0,
      offset: 0
    }, this.handleBackspace), this.listen();
  }
  addBinding(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {}, s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : {};
    const n = Oc(t);
    if (n == null) {
      Lc.warn("Attempted to add invalid keyboard binding", n);
      return;
    }
    typeof e == "function" && (e = {
      handler: e
    }), typeof s == "function" && (s = {
      handler: s
    }), (Array.isArray(n.key) ? n.key : [n.key]).forEach((l) => {
      const o = {
        ...n,
        key: l,
        ...e,
        ...s
      };
      this.bindings[o.key] = this.bindings[o.key] || [], this.bindings[o.key].push(o);
    });
  }
  listen() {
    this.quill.root.addEventListener("keydown", (t) => {
      if (t.defaultPrevented || t.isComposing || t.keyCode === 229 && (t.key === "Enter" || t.key === "Backspace"))
        return;
      const n = (this.bindings[t.key] || []).concat(this.bindings[t.which] || []).filter((x) => Ne.match(t, x));
      if (n.length === 0)
        return;
      const i = f.find(t.target, !0);
      if (i && i.scroll !== this.quill.scroll)
        return;
      const l = this.quill.getSelection();
      if (l == null || !this.quill.hasFocus())
        return;
      const [o, a] = this.quill.getLine(l.index), [c, u] = this.quill.getLeaf(l.index), [h, d] = l.length === 0 ? [c, u] : this.quill.getLeaf(l.index + l.length), m = c instanceof de ? c.value().slice(0, u) : "", g = h instanceof de ? h.value().slice(d) : "", E = {
        collapsed: l.length === 0,
        // @ts-expect-error Fix me later
        empty: l.length === 0 && o.length() <= 1,
        format: this.quill.getFormat(l),
        line: o,
        offset: a,
        prefix: m,
        suffix: g,
        event: t
      };
      n.some((x) => {
        if (x.collapsed != null && x.collapsed !== E.collapsed || x.empty != null && x.empty !== E.empty || x.offset != null && x.offset !== E.offset)
          return !1;
        if (Array.isArray(x.format)) {
          if (x.format.every((A) => E.format[A] == null))
            return !1;
        } else if (typeof x.format == "object" && !Object.keys(x.format).every((A) => x.format[A] === !0 ? E.format[A] != null : x.format[A] === !1 ? E.format[A] == null : cs(x.format[A], E.format[A])))
          return !1;
        return x.prefix != null && !x.prefix.test(E.prefix) || x.suffix != null && !x.suffix.test(E.suffix) ? !1 : x.handler.call(this, l, E, x) !== !0;
      }) && t.preventDefault();
    });
  }
  handleBackspace(t, e) {
    const s = /[\uD800-\uDBFF][\uDC00-\uDFFF]$/.test(e.prefix) ? 2 : 1;
    if (t.index === 0 || this.quill.getLength() <= 1)
      return;
    let n = {};
    const [i] = this.quill.getLine(t.index);
    let l = new v().retain(t.index - s).delete(s);
    if (e.offset === 0) {
      const [o] = this.quill.getLine(t.index - 1);
      if (o && !(o.statics.blotName === "block" && o.length() <= 1)) {
        const c = i.formats(), u = this.quill.getFormat(t.index - 1, 1);
        if (n = P.AttributeMap.diff(c, u) || {}, Object.keys(n).length > 0) {
          const h = new v().retain(t.index + i.length() - 2).retain(1, n);
          l = l.compose(h);
        }
      }
    }
    this.quill.updateContents(l, f.sources.USER), this.quill.focus();
  }
  handleDelete(t, e) {
    const s = /^[\uD800-\uDBFF][\uDC00-\uDFFF]/.test(e.suffix) ? 2 : 1;
    if (t.index >= this.quill.getLength() - s)
      return;
    let n = {};
    const [i] = this.quill.getLine(t.index);
    let l = new v().retain(t.index).delete(s);
    if (e.offset >= i.length() - 1) {
      const [o] = this.quill.getLine(t.index + 1);
      if (o) {
        const a = i.formats(), c = this.quill.getFormat(t.index, 1);
        n = P.AttributeMap.diff(a, c) || {}, Object.keys(n).length > 0 && (l = l.retain(o.length() - 1).retain(1, n));
      }
    }
    this.quill.updateContents(l, f.sources.USER), this.quill.focus();
  }
  handleDeleteRange(t) {
    ys({
      range: t,
      quill: this.quill
    }), this.quill.focus();
  }
  handleEnter(t, e) {
    const s = Object.keys(e.format).reduce((i, l) => (this.quill.scroll.query(l, N.BLOCK) && !Array.isArray(e.format[l]) && (i[l] = e.format[l]), i), {}), n = new v().retain(t.index).delete(t.length).insert(`
`, s);
    this.quill.updateContents(n, f.sources.USER), this.quill.setSelection(t.index + 1, f.sources.SILENT), this.quill.focus();
  }
}
const Cc = {
  bindings: {
    bold: Ie("bold"),
    italic: Ie("italic"),
    underline: Ie("underline"),
    indent: {
      // highlight tab or tab at beginning of list, indent or blockquote
      key: "Tab",
      format: ["blockquote", "indent", "list"],
      handler(r, t) {
        return t.collapsed && t.offset !== 0 ? !0 : (this.quill.format("indent", "+1", f.sources.USER), !1);
      }
    },
    outdent: {
      key: "Tab",
      shiftKey: !0,
      format: ["blockquote", "indent", "list"],
      // highlight tab or tab at beginning of list, indent or blockquote
      handler(r, t) {
        return t.collapsed && t.offset !== 0 ? !0 : (this.quill.format("indent", "-1", f.sources.USER), !1);
      }
    },
    "outdent backspace": {
      key: "Backspace",
      collapsed: !0,
      shiftKey: null,
      metaKey: null,
      ctrlKey: null,
      altKey: null,
      format: ["indent", "list"],
      offset: 0,
      handler(r, t) {
        t.format.indent != null ? this.quill.format("indent", "-1", f.sources.USER) : t.format.list != null && this.quill.format("list", !1, f.sources.USER);
      }
    },
    "indent code-block": nr(!0),
    "outdent code-block": nr(!1),
    "remove tab": {
      key: "Tab",
      shiftKey: !0,
      collapsed: !0,
      prefix: /\t$/,
      handler(r) {
        this.quill.deleteText(r.index - 1, 1, f.sources.USER);
      }
    },
    tab: {
      key: "Tab",
      handler(r, t) {
        if (t.format.table)
          return !0;
        this.quill.history.cutoff();
        const e = new v().retain(r.index).delete(r.length).insert("	");
        return this.quill.updateContents(e, f.sources.USER), this.quill.history.cutoff(), this.quill.setSelection(r.index + 1, f.sources.SILENT), !1;
      }
    },
    "blockquote empty enter": {
      key: "Enter",
      collapsed: !0,
      format: ["blockquote"],
      empty: !0,
      handler() {
        this.quill.format("blockquote", !1, f.sources.USER);
      }
    },
    "list empty enter": {
      key: "Enter",
      collapsed: !0,
      format: ["list"],
      empty: !0,
      handler(r, t) {
        const e = {
          list: !1
        };
        t.format.indent && (e.indent = !1), this.quill.formatLine(r.index, r.length, e, f.sources.USER);
      }
    },
    "checklist enter": {
      key: "Enter",
      collapsed: !0,
      format: {
        list: "checked"
      },
      handler(r) {
        const [t, e] = this.quill.getLine(r.index), s = {
          // @ts-expect-error Fix me later
          ...t.formats(),
          list: "checked"
        }, n = new v().retain(r.index).insert(`
`, s).retain(t.length() - e - 1).retain(1, {
          list: "unchecked"
        });
        this.quill.updateContents(n, f.sources.USER), this.quill.setSelection(r.index + 1, f.sources.SILENT), this.quill.scrollSelectionIntoView();
      }
    },
    "header enter": {
      key: "Enter",
      collapsed: !0,
      format: ["header"],
      suffix: /^$/,
      handler(r, t) {
        const [e, s] = this.quill.getLine(r.index), n = new v().retain(r.index).insert(`
`, t.format).retain(e.length() - s - 1).retain(1, {
          header: null
        });
        this.quill.updateContents(n, f.sources.USER), this.quill.setSelection(r.index + 1, f.sources.SILENT), this.quill.scrollSelectionIntoView();
      }
    },
    "table backspace": {
      key: "Backspace",
      format: ["table"],
      collapsed: !0,
      offset: 0,
      handler() {
      }
    },
    "table delete": {
      key: "Delete",
      format: ["table"],
      collapsed: !0,
      suffix: /^$/,
      handler() {
      }
    },
    "table enter": {
      key: "Enter",
      shiftKey: null,
      format: ["table"],
      handler(r) {
        const t = this.quill.getModule("table");
        if (t) {
          const [e, s, n, i] = t.getTable(r), l = kc(e, s, n, i);
          if (l == null)
            return;
          let o = e.offset();
          if (l < 0) {
            const a = new v().retain(o).insert(`
`);
            this.quill.updateContents(a, f.sources.USER), this.quill.setSelection(r.index + 1, r.length, f.sources.SILENT);
          } else if (l > 0) {
            o += e.length();
            const a = new v().retain(o).insert(`
`);
            this.quill.updateContents(a, f.sources.USER), this.quill.setSelection(o, f.sources.USER);
          }
        }
      }
    },
    "table tab": {
      key: "Tab",
      shiftKey: null,
      format: ["table"],
      handler(r, t) {
        const {
          event: e,
          line: s
        } = t, n = s.offset(this.quill.scroll);
        e.shiftKey ? this.quill.setSelection(n - 1, f.sources.USER) : this.quill.setSelection(n + s.length(), f.sources.USER);
      }
    },
    "list autofill": {
      key: " ",
      shiftKey: null,
      collapsed: !0,
      format: {
        "code-block": !1,
        blockquote: !1,
        table: !1
      },
      prefix: /^\s*?(\d+\.|-|\*|\[ ?\]|\[x\])$/,
      handler(r, t) {
        if (this.quill.scroll.query("list") == null)
          return !0;
        const {
          length: e
        } = t.prefix, [s, n] = this.quill.getLine(r.index);
        if (n > e)
          return !0;
        let i;
        switch (t.prefix.trim()) {
          case "[]":
          case "[ ]":
            i = "unchecked";
            break;
          case "[x]":
            i = "checked";
            break;
          case "-":
          case "*":
            i = "bullet";
            break;
          default:
            i = "ordered";
        }
        this.quill.insertText(r.index, " ", f.sources.USER), this.quill.history.cutoff();
        const l = new v().retain(r.index - n).delete(e + 1).retain(s.length() - 2 - n).retain(1, {
          list: i
        });
        return this.quill.updateContents(l, f.sources.USER), this.quill.history.cutoff(), this.quill.setSelection(r.index - e, f.sources.SILENT), !1;
      }
    },
    "code exit": {
      key: "Enter",
      collapsed: !0,
      format: ["code-block"],
      prefix: /^$/,
      suffix: /^\s*$/,
      handler(r) {
        const [t, e] = this.quill.getLine(r.index);
        let s = 2, n = t;
        for (; n != null && n.length() <= 1 && n.formats()["code-block"]; )
          if (n = n.prev, s -= 1, s <= 0) {
            const i = new v().retain(r.index + t.length() - e - 2).retain(1, {
              "code-block": null
            }).delete(1);
            return this.quill.updateContents(i, f.sources.USER), this.quill.setSelection(r.index - 1, f.sources.SILENT), !1;
          }
        return !0;
      }
    },
    "embed left": ie("ArrowLeft", !1),
    "embed left shift": ie("ArrowLeft", !0),
    "embed right": ie("ArrowRight", !1),
    "embed right shift": ie("ArrowRight", !0),
    "table down": ir(!1),
    "table up": ir(!0)
  }
};
Ne.DEFAULTS = Cc;
function nr(r) {
  return {
    key: "Tab",
    shiftKey: !r,
    format: {
      "code-block": !0
    },
    handler(t, e) {
      let {
        event: s
      } = e;
      const n = this.quill.scroll.query("code-block"), {
        TAB: i
      } = n;
      if (t.length === 0 && !s.shiftKey) {
        this.quill.insertText(t.index, i, f.sources.USER), this.quill.setSelection(t.index + i.length, f.sources.SILENT);
        return;
      }
      const l = t.length === 0 ? this.quill.getLines(t.index, 1) : this.quill.getLines(t);
      let {
        index: o,
        length: a
      } = t;
      l.forEach((c, u) => {
        r ? (c.insertAt(0, i), u === 0 ? o += i.length : a += i.length) : c.domNode.textContent.startsWith(i) && (c.deleteAt(0, i.length), u === 0 ? o -= i.length : a -= i.length);
      }), this.quill.update(f.sources.USER), this.quill.setSelection(o, a, f.sources.SILENT);
    }
  };
}
function ie(r, t) {
  return {
    key: r,
    shiftKey: t,
    altKey: null,
    [r === "ArrowLeft" ? "prefix" : "suffix"]: /^$/,
    handler(s) {
      let {
        index: n
      } = s;
      r === "ArrowRight" && (n += s.length + 1);
      const [i] = this.quill.getLeaf(n);
      return i instanceof O ? (r === "ArrowLeft" ? t ? this.quill.setSelection(s.index - 1, s.length + 1, f.sources.USER) : this.quill.setSelection(s.index - 1, f.sources.USER) : t ? this.quill.setSelection(s.index, s.length + 1, f.sources.USER) : this.quill.setSelection(s.index + s.length + 1, f.sources.USER), !1) : !0;
    }
  };
}
function Ie(r) {
  return {
    key: r[0],
    shortKey: !0,
    handler(t, e) {
      this.quill.format(r, !e.format[r], f.sources.USER);
    }
  };
}
function ir(r) {
  return {
    key: r ? "ArrowUp" : "ArrowDown",
    collapsed: !0,
    format: ["table"],
    handler(t, e) {
      const s = r ? "prev" : "next", n = e.line, i = n.parent[s];
      if (i != null) {
        if (i.statics.blotName === "table-row") {
          let l = i.children.head, o = n;
          for (; o.prev != null; )
            o = o.prev, l = l.next;
          const a = l.offset(this.quill.scroll) + Math.min(e.offset, l.length() - 1);
          this.quill.setSelection(a, 0, f.sources.USER);
        }
      } else {
        const l = n.table()[s];
        l != null && (r ? this.quill.setSelection(l.offset(this.quill.scroll) + l.length() - 1, 0, f.sources.USER) : this.quill.setSelection(l.offset(this.quill.scroll), 0, f.sources.USER));
      }
      return !1;
    }
  };
}
function Oc(r) {
  if (typeof r == "string" || typeof r == "number")
    r = {
      key: r
    };
  else if (typeof r == "object")
    r = Lt(r);
  else
    return null;
  return r.shortKey && (r[Sc] = r.shortKey, delete r.shortKey), r;
}
function ys(r) {
  let {
    quill: t,
    range: e
  } = r;
  const s = t.getLines(e);
  let n = {};
  if (s.length > 1) {
    const i = s[0].formats(), l = s[s.length - 1].formats();
    n = P.AttributeMap.diff(l, i) || {};
  }
  t.deleteText(e, f.sources.USER), Object.keys(n).length > 0 && t.formatLine(e.index, 1, n, f.sources.USER), t.setSelection(e.index, f.sources.SILENT);
}
function kc(r, t, e, s) {
  return t.prev == null && t.next == null ? e.prev == null && e.next == null ? s === 0 ? -1 : 1 : e.prev == null ? -1 : 1 : t.prev == null ? -1 : t.next == null ? 1 : null;
}
const Ic = /font-weight:\s*normal/, Rc = ["P", "OL", "UL"], lr = (r) => r && Rc.includes(r.tagName), Bc = (r) => {
  Array.from(r.querySelectorAll("br")).filter((t) => lr(t.previousElementSibling) && lr(t.nextElementSibling)).forEach((t) => {
    var e;
    (e = t.parentNode) == null || e.removeChild(t);
  });
}, _c = (r) => {
  Array.from(r.querySelectorAll('b[style*="font-weight"]')).filter((t) => {
    var e;
    return (e = t.getAttribute("style")) == null ? void 0 : e.match(Ic);
  }).forEach((t) => {
    var s;
    const e = r.createDocumentFragment();
    e.append(...t.childNodes), (s = t.parentNode) == null || s.replaceChild(e, t);
  });
};
function Mc(r) {
  r.querySelector('[id^="docs-internal-guid-"]') && (_c(r), Bc(r));
}
const Dc = /\bmso-list:[^;]*ignore/i, $c = /\bmso-list:[^;]*\bl(\d+)/i, Pc = /\bmso-list:[^;]*\blevel(\d+)/i, Uc = (r, t) => {
  const e = r.getAttribute("style"), s = e == null ? void 0 : e.match($c);
  if (!s)
    return null;
  const n = Number(s[1]), i = e == null ? void 0 : e.match(Pc), l = i ? Number(i[1]) : 1, o = new RegExp(`@list l${n}:level${l}\\s*\\{[^\\}]*mso-level-number-format:\\s*([\\w-]+)`, "i"), a = t.match(o), c = a && a[1] === "bullet" ? "bullet" : "ordered";
  return {
    id: n,
    indent: l,
    type: c,
    element: r
  };
}, jc = (r) => {
  var l, o;
  const t = Array.from(r.querySelectorAll("[style*=mso-list]")), e = [], s = [];
  t.forEach((a) => {
    (a.getAttribute("style") || "").match(Dc) ? e.push(a) : s.push(a);
  }), e.forEach((a) => {
    var c;
    return (c = a.parentNode) == null ? void 0 : c.removeChild(a);
  });
  const n = r.documentElement.innerHTML, i = s.map((a) => Uc(a, n)).filter((a) => a);
  for (; i.length; ) {
    const a = [];
    let c = i.shift();
    for (; c; )
      a.push(c), c = i.length && ((l = i[0]) == null ? void 0 : l.element) === c.element.nextElementSibling && // Different id means the next item doesn't belong to this group.
      i[0].id === c.id ? i.shift() : null;
    const u = document.createElement("ul");
    a.forEach((m) => {
      const g = document.createElement("li");
      g.setAttribute("data-list", m.type), m.indent > 1 && g.setAttribute("class", `ql-indent-${m.indent - 1}`), g.innerHTML = m.element.innerHTML, u.appendChild(g);
    });
    const h = (o = a[0]) == null ? void 0 : o.element, {
      parentNode: d
    } = h ?? {};
    h && (d == null || d.replaceChild(u, h)), a.slice(1).forEach((m) => {
      let {
        element: g
      } = m;
      d == null || d.removeChild(g);
    });
  }
};
function Fc(r) {
  r.documentElement.getAttribute("xmlns:w") === "urn:schemas-microsoft-com:office:word" && jc(r);
}
const Hc = [Fc, Mc], zc = (r) => {
  r.documentElement && Hc.forEach((t) => {
    t(r);
  });
}, Vc = rt("quill:clipboard"), Kc = [[Node.TEXT_NODE, nu], [Node.TEXT_NODE, ar], ["br", Yc], [Node.ELEMENT_NODE, ar], [Node.ELEMENT_NODE, Xc], [Node.ELEMENT_NODE, Wc], [Node.ELEMENT_NODE, su], ["li", tu], ["ol, ul", eu], ["pre", Jc], ["tr", ru], ["b", Re("bold")], ["i", Re("italic")], ["strike", Re("strike")], ["style", Qc]], Gc = [Ac, Qr].reduce((r, t) => (r[t.keyName] = t, r), {}), or = [Yr, ps, gs, en, nn, on].reduce((r, t) => (r[t.keyName] = t, r), {});
class an extends z {
  constructor(t, e) {
    super(t, e), this.quill.root.addEventListener("copy", (s) => this.onCaptureCopy(s, !1)), this.quill.root.addEventListener("cut", (s) => this.onCaptureCopy(s, !0)), this.quill.root.addEventListener("paste", this.onCapturePaste.bind(this)), this.matchers = [], Kc.concat(this.options.matchers ?? []).forEach((s) => {
      let [n, i] = s;
      this.addMatcher(n, i);
    });
  }
  addMatcher(t, e) {
    this.matchers.push([t, e]);
  }
  convert(t) {
    let {
      html: e,
      text: s
    } = t, n = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : {};
    if (n[C.blotName])
      return new v().insert(s || "", {
        [C.blotName]: n[C.blotName]
      });
    if (!e)
      return new v().insert(s || "", n);
    const i = this.convertHTML(e);
    return Yt(i, `
`) && (i.ops[i.ops.length - 1].attributes == null || n.table) ? i.compose(new v().retain(i.length() - 1).delete(1)) : i;
  }
  normalizeHTML(t) {
    zc(t);
  }
  convertHTML(t) {
    const e = new DOMParser().parseFromString(t, "text/html");
    this.normalizeHTML(e);
    const s = e.body, n = /* @__PURE__ */ new WeakMap(), [i, l] = this.prepareMatching(s, n);
    return vs(this.quill.scroll, s, i, l, n);
  }
  dangerouslyPasteHTML(t, e) {
    let s = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : f.sources.API;
    if (typeof t == "string") {
      const n = this.convert({
        html: t,
        text: ""
      });
      this.quill.setContents(n, e), this.quill.setSelection(0, f.sources.SILENT);
    } else {
      const n = this.convert({
        html: e,
        text: ""
      });
      this.quill.updateContents(new v().retain(t).concat(n), s), this.quill.setSelection(t + n.length(), f.sources.SILENT);
    }
  }
  onCaptureCopy(t) {
    var l, o;
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1;
    if (t.defaultPrevented)
      return;
    t.preventDefault();
    const [s] = this.quill.selection.getRange();
    if (s == null)
      return;
    const {
      html: n,
      text: i
    } = this.onCopy(s, e);
    (l = t.clipboardData) == null || l.setData("text/plain", i), (o = t.clipboardData) == null || o.setData("text/html", n), e && ys({
      range: s,
      quill: this.quill
    });
  }
  /*
   * https://www.iana.org/assignments/media-types/text/uri-list
   */
  normalizeURIList(t) {
    return t.split(/\r?\n/).filter((e) => e[0] !== "#").join(`
`);
  }
  onCapturePaste(t) {
    var l, o, a, c, u;
    if (t.defaultPrevented || !this.quill.isEnabled())
      return;
    t.preventDefault();
    const e = this.quill.getSelection(!0);
    if (e == null)
      return;
    const s = (l = t.clipboardData) == null ? void 0 : l.getData("text/html");
    let n = (o = t.clipboardData) == null ? void 0 : o.getData("text/plain");
    if (!s && !n) {
      const h = (a = t.clipboardData) == null ? void 0 : a.getData("text/uri-list");
      h && (n = this.normalizeURIList(h));
    }
    const i = Array.from(((c = t.clipboardData) == null ? void 0 : c.files) || []);
    if (!s && i.length > 0) {
      this.quill.uploader.upload(e, i);
      return;
    }
    if (s && i.length > 0) {
      const h = new DOMParser().parseFromString(s, "text/html");
      if (h.body.childElementCount === 1 && ((u = h.body.firstElementChild) == null ? void 0 : u.tagName) === "IMG") {
        this.quill.uploader.upload(e, i);
        return;
      }
    }
    this.onPaste(e, {
      html: s,
      text: n
    });
  }
  onCopy(t) {
    const e = this.quill.getText(t);
    return {
      html: this.quill.getSemanticHTML(t),
      text: e
    };
  }
  onPaste(t, e) {
    let {
      text: s,
      html: n
    } = e;
    const i = this.quill.getFormat(t.index), l = this.convert({
      text: s,
      html: n
    }, i);
    Vc.log("onPaste", l, {
      text: s,
      html: n
    });
    const o = new v().retain(t.index).delete(t.length).concat(l);
    this.quill.updateContents(o, f.sources.USER), this.quill.setSelection(o.length() - t.length, f.sources.SILENT), this.quill.scrollSelectionIntoView();
  }
  prepareMatching(t, e) {
    const s = [], n = [];
    return this.matchers.forEach((i) => {
      const [l, o] = i;
      switch (l) {
        case Node.TEXT_NODE:
          n.push(o);
          break;
        case Node.ELEMENT_NODE:
          s.push(o);
          break;
        default:
          Array.from(t.querySelectorAll(l)).forEach((a) => {
            if (e.has(a)) {
              const c = e.get(a);
              c == null || c.push(o);
            } else
              e.set(a, [o]);
          });
          break;
      }
    }), [s, n];
  }
}
p(an, "DEFAULTS", {
  matchers: []
});
function vt(r, t, e, s) {
  return s.query(t) ? r.reduce((n, i) => {
    if (!i.insert)
      return n;
    if (i.attributes && i.attributes[t])
      return n.push(i);
    const l = e ? {
      [t]: e
    } : {};
    return n.insert(i.insert, {
      ...l,
      ...i.attributes
    });
  }, new v()) : r;
}
function Yt(r, t) {
  let e = "";
  for (let s = r.ops.length - 1; s >= 0 && e.length < t.length; --s) {
    const n = r.ops[s];
    if (typeof n.insert != "string")
      break;
    e = n.insert + e;
  }
  return e.slice(-1 * t.length) === t;
}
function it(r, t) {
  if (!(r instanceof Element))
    return !1;
  const e = t.query(r);
  return e && e.prototype instanceof O ? !1 : ["address", "article", "blockquote", "canvas", "dd", "div", "dl", "dt", "fieldset", "figcaption", "figure", "footer", "form", "h1", "h2", "h3", "h4", "h5", "h6", "header", "iframe", "li", "main", "nav", "ol", "output", "p", "pre", "section", "table", "td", "tr", "ul", "video"].includes(r.tagName.toLowerCase());
}
function Zc(r, t) {
  return r.previousElementSibling && r.nextElementSibling && !it(r.previousElementSibling, t) && !it(r.nextElementSibling, t);
}
const le = /* @__PURE__ */ new WeakMap();
function cn(r) {
  return r == null ? !1 : (le.has(r) || (r.tagName === "PRE" ? le.set(r, !0) : le.set(r, cn(r.parentNode))), le.get(r));
}
function vs(r, t, e, s, n) {
  return t.nodeType === t.TEXT_NODE ? s.reduce((i, l) => l(t, i, r), new v()) : t.nodeType === t.ELEMENT_NODE ? Array.from(t.childNodes || []).reduce((i, l) => {
    let o = vs(r, l, e, s, n);
    return l.nodeType === t.ELEMENT_NODE && (o = e.reduce((a, c) => c(l, a, r), o), o = (n.get(l) || []).reduce((a, c) => c(l, a, r), o)), i.concat(o);
  }, new v()) : new v();
}
function Re(r) {
  return (t, e, s) => vt(e, r, !0, s);
}
function Wc(r, t, e) {
  const s = W.keys(r), n = F.keys(r), i = ut.keys(r), l = {};
  return s.concat(n).concat(i).forEach((o) => {
    let a = e.query(o, N.ATTRIBUTE);
    a != null && (l[a.attrName] = a.value(r), l[a.attrName]) || (a = Gc[o], a != null && (a.attrName === o || a.keyName === o) && (l[a.attrName] = a.value(r) || void 0), a = or[o], a != null && (a.attrName === o || a.keyName === o) && (a = or[o], l[a.attrName] = a.value(r) || void 0));
  }), Object.entries(l).reduce((o, a) => {
    let [c, u] = a;
    return vt(o, c, u, e);
  }, t);
}
function Xc(r, t, e) {
  const s = e.query(r);
  if (s == null)
    return t;
  if (s.prototype instanceof O) {
    const n = {}, i = s.value(r);
    if (i != null)
      return n[s.blotName] = i, new v().insert(n, s.formats(r, e));
  } else if (s.prototype instanceof Kt && !Yt(t, `
`) && t.insert(`
`), "blotName" in s && "formats" in s && typeof s.formats == "function")
    return vt(t, s.blotName, s.formats(r, e), e);
  return t;
}
function Yc(r, t) {
  return Yt(t, `
`) || t.insert(`
`), t;
}
function Jc(r, t, e) {
  const s = e.query("code-block"), n = s && "formats" in s && typeof s.formats == "function" ? s.formats(r, e) : !0;
  return vt(t, "code-block", n, e);
}
function Qc() {
  return new v();
}
function tu(r, t, e) {
  const s = e.query(r);
  if (s == null || // @ts-expect-error
  s.blotName !== "list" || !Yt(t, `
`))
    return t;
  let n = -1, i = r.parentNode;
  for (; i != null; )
    ["OL", "UL"].includes(i.tagName) && (n += 1), i = i.parentNode;
  return n <= 0 ? t : t.reduce((l, o) => o.insert ? o.attributes && typeof o.attributes.indent == "number" ? l.push(o) : l.insert(o.insert, {
    indent: n,
    ...o.attributes || {}
  }) : l, new v());
}
function eu(r, t, e) {
  const s = r;
  let n = s.tagName === "OL" ? "ordered" : "bullet";
  const i = s.getAttribute("data-checked");
  return i && (n = i === "true" ? "checked" : "unchecked"), vt(t, "list", n, e);
}
function ar(r, t, e) {
  if (!Yt(t, `
`)) {
    if (it(r, e) && (r.childNodes.length > 0 || r instanceof HTMLParagraphElement))
      return t.insert(`
`);
    if (t.length() > 0 && r.nextSibling) {
      let s = r.nextSibling;
      for (; s != null; ) {
        if (it(s, e))
          return t.insert(`
`);
        const n = e.query(s);
        if (n && n.prototype instanceof B)
          return t.insert(`
`);
        s = s.firstChild;
      }
    }
  }
  return t;
}
function su(r, t, e) {
  var i;
  const s = {}, n = r.style || {};
  return n.fontStyle === "italic" && (s.italic = !0), n.textDecoration === "underline" && (s.underline = !0), n.textDecoration === "line-through" && (s.strike = !0), ((i = n.fontWeight) != null && i.startsWith("bold") || // @ts-expect-error Fix me later
  parseInt(n.fontWeight, 10) >= 700) && (s.bold = !0), t = Object.entries(s).reduce((l, o) => {
    let [a, c] = o;
    return vt(l, a, c, e);
  }, t), parseFloat(n.textIndent || 0) > 0 ? new v().insert("	").concat(t) : t;
}
function ru(r, t, e) {
  var n, i;
  const s = ((n = r.parentElement) == null ? void 0 : n.tagName) === "TABLE" ? r.parentElement : (i = r.parentElement) == null ? void 0 : i.parentElement;
  if (s != null) {
    const o = Array.from(s.querySelectorAll("tr")).indexOf(r) + 1;
    return vt(t, "table", o, e);
  }
  return t;
}
function nu(r, t, e) {
  var n;
  let s = r.data;
  if (((n = r.parentElement) == null ? void 0 : n.tagName) === "O:P")
    return t.insert(s.trim());
  if (!cn(r)) {
    if (s.trim().length === 0 && s.includes(`
`) && !Zc(r, e))
      return t;
    const i = (l, o) => {
      const a = o.replace(/[^\u00a0]/g, "");
      return a.length < 1 && l ? " " : a;
    };
    s = s.replace(/\r\n/g, " ").replace(/\n/g, " "), s = s.replace(/\s\s+/g, i.bind(i, !0)), (r.previousSibling == null && r.parentElement != null && it(r.parentElement, e) || r.previousSibling instanceof Element && it(r.previousSibling, e)) && (s = s.replace(/^\s+/, i.bind(i, !1))), (r.nextSibling == null && r.parentElement != null && it(r.parentElement, e) || r.nextSibling instanceof Element && it(r.nextSibling, e)) && (s = s.replace(/\s+$/, i.bind(i, !1)));
  }
  return t.insert(s);
}
class un extends z {
  constructor(e, s) {
    super(e, s);
    p(this, "lastRecorded", 0);
    p(this, "ignoreChange", !1);
    p(this, "stack", {
      undo: [],
      redo: []
    });
    p(this, "currentRange", null);
    this.quill.on(f.events.EDITOR_CHANGE, (n, i, l, o) => {
      n === f.events.SELECTION_CHANGE ? i && o !== f.sources.SILENT && (this.currentRange = i) : n === f.events.TEXT_CHANGE && (this.ignoreChange || (!this.options.userOnly || o === f.sources.USER ? this.record(i, l) : this.transform(i)), this.currentRange = We(this.currentRange, i));
    }), this.quill.keyboard.addBinding({
      key: "z",
      shortKey: !0
    }, this.undo.bind(this)), this.quill.keyboard.addBinding({
      key: ["z", "Z"],
      shortKey: !0,
      shiftKey: !0
    }, this.redo.bind(this)), /Win/i.test(navigator.platform) && this.quill.keyboard.addBinding({
      key: "y",
      shortKey: !0
    }, this.redo.bind(this)), this.quill.root.addEventListener("beforeinput", (n) => {
      n.inputType === "historyUndo" ? (this.undo(), n.preventDefault()) : n.inputType === "historyRedo" && (this.redo(), n.preventDefault());
    });
  }
  change(e, s) {
    if (this.stack[e].length === 0)
      return;
    const n = this.stack[e].pop();
    if (!n)
      return;
    const i = this.quill.getContents(), l = n.delta.invert(i);
    this.stack[s].push({
      delta: l,
      range: We(n.range, l)
    }), this.lastRecorded = 0, this.ignoreChange = !0, this.quill.updateContents(n.delta, f.sources.USER), this.ignoreChange = !1, this.restoreSelection(n);
  }
  clear() {
    this.stack = {
      undo: [],
      redo: []
    };
  }
  cutoff() {
    this.lastRecorded = 0;
  }
  record(e, s) {
    if (e.ops.length === 0)
      return;
    this.stack.redo = [];
    let n = e.invert(s), i = this.currentRange;
    const l = Date.now();
    if (
      // @ts-expect-error Fix me later
      this.lastRecorded + this.options.delay > l && this.stack.undo.length > 0
    ) {
      const o = this.stack.undo.pop();
      o && (n = n.compose(o.delta), i = o.range);
    } else
      this.lastRecorded = l;
    n.length() !== 0 && (this.stack.undo.push({
      delta: n,
      range: i
    }), this.stack.undo.length > this.options.maxStack && this.stack.undo.shift());
  }
  redo() {
    this.change("redo", "undo");
  }
  transform(e) {
    cr(this.stack.undo, e), cr(this.stack.redo, e);
  }
  undo() {
    this.change("undo", "redo");
  }
  restoreSelection(e) {
    if (e.range)
      this.quill.setSelection(e.range, f.sources.USER);
    else {
      const s = lu(this.quill.scroll, e.delta);
      this.quill.setSelection(s, f.sources.USER);
    }
  }
}
p(un, "DEFAULTS", {
  delay: 1e3,
  maxStack: 100,
  userOnly: !1
});
function cr(r, t) {
  let e = t;
  for (let s = r.length - 1; s >= 0; s -= 1) {
    const n = r[s];
    r[s] = {
      delta: e.transform(n.delta, !0),
      range: n.range && We(n.range, e)
    }, e = n.delta.transform(e), r[s].delta.length() === 0 && r.splice(s, 1);
  }
}
function iu(r, t) {
  const e = t.ops[t.ops.length - 1];
  return e == null ? !1 : e.insert != null ? typeof e.insert == "string" && e.insert.endsWith(`
`) : e.attributes != null ? Object.keys(e.attributes).some((s) => r.query(s, N.BLOCK) != null) : !1;
}
function lu(r, t) {
  const e = t.reduce((n, i) => n + (i.delete || 0), 0);
  let s = t.length() - e;
  return iu(r, t) && (s -= 1), s;
}
function We(r, t) {
  if (!r)
    return r;
  const e = t.transformPosition(r.index), s = t.transformPosition(r.index + r.length);
  return {
    index: e,
    length: s - e
  };
}
class hn extends z {
  constructor(t, e) {
    super(t, e), t.root.addEventListener("drop", (s) => {
      var l;
      s.preventDefault();
      let n = null;
      if (document.caretRangeFromPoint)
        n = document.caretRangeFromPoint(s.clientX, s.clientY);
      else if (document.caretPositionFromPoint) {
        const o = document.caretPositionFromPoint(s.clientX, s.clientY);
        n = document.createRange(), n.setStart(o.offsetNode, o.offset), n.setEnd(o.offsetNode, o.offset);
      }
      const i = n && t.selection.normalizeNative(n);
      if (i) {
        const o = t.selection.normalizedToRange(i);
        (l = s.dataTransfer) != null && l.files && this.upload(o, s.dataTransfer.files);
      }
    });
  }
  upload(t, e) {
    const s = [];
    Array.from(e).forEach((n) => {
      var i;
      n && ((i = this.options.mimetypes) != null && i.includes(n.type)) && s.push(n);
    }), s.length > 0 && this.options.handler.call(this, t, s);
  }
}
hn.DEFAULTS = {
  mimetypes: ["image/png", "image/jpeg"],
  handler(r, t) {
    if (!this.quill.scroll.query("image"))
      return;
    const e = t.map((s) => new Promise((n) => {
      const i = new FileReader();
      i.onload = () => {
        n(i.result);
      }, i.readAsDataURL(s);
    }));
    Promise.all(e).then((s) => {
      const n = s.reduce((i, l) => i.insert({
        image: l
      }), new v().retain(r.index).delete(r.length));
      this.quill.updateContents(n, b.sources.USER), this.quill.setSelection(r.index + s.length, b.sources.SILENT);
    });
  }
};
const ou = ["insertText", "insertReplacementText"];
class au extends z {
  constructor(t, e) {
    super(t, e), t.root.addEventListener("beforeinput", (s) => {
      this.handleBeforeInput(s);
    }), /Android/i.test(navigator.userAgent) || t.on(f.events.COMPOSITION_BEFORE_START, () => {
      this.handleCompositionStart();
    });
  }
  deleteRange(t) {
    ys({
      range: t,
      quill: this.quill
    });
  }
  replaceText(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : "";
    if (t.length === 0)
      return !1;
    if (e) {
      const s = this.quill.getFormat(t.index, 1);
      this.deleteRange(t), this.quill.updateContents(new v().retain(t.index).insert(e, s), f.sources.USER);
    } else
      this.deleteRange(t);
    return this.quill.setSelection(t.index + e.length, 0, f.sources.SILENT), !0;
  }
  handleBeforeInput(t) {
    if (this.quill.composition.isComposing || t.defaultPrevented || !ou.includes(t.inputType))
      return;
    const e = t.getTargetRanges ? t.getTargetRanges()[0] : null;
    if (!e || e.collapsed === !0)
      return;
    const s = cu(t);
    if (s == null)
      return;
    const n = this.quill.selection.normalizeNative(e), i = n ? this.quill.selection.normalizedToRange(n) : null;
    i && this.replaceText(i, s) && t.preventDefault();
  }
  handleCompositionStart() {
    const t = this.quill.getSelection();
    t && this.replaceText(t);
  }
}
function cu(r) {
  var t;
  return typeof r.data == "string" ? r.data : (t = r.dataTransfer) != null && t.types.includes("text/plain") ? r.dataTransfer.getData("text/plain") : null;
}
const uu = /Mac/i.test(navigator.platform), hu = 100, fu = (r) => !!(r.key === "ArrowLeft" || r.key === "ArrowRight" || // RTL scripts or moving from the end of the previous line
r.key === "ArrowUp" || r.key === "ArrowDown" || r.key === "Home" || uu && r.key === "a" && r.ctrlKey === !0);
class du extends z {
  constructor(e, s) {
    super(e, s);
    p(this, "isListening", !1);
    p(this, "selectionChangeDeadline", 0);
    this.handleArrowKeys(), this.handleNavigationShortcuts();
  }
  handleArrowKeys() {
    this.quill.keyboard.addBinding({
      key: ["ArrowLeft", "ArrowRight"],
      offset: 0,
      shiftKey: null,
      handler(e, s) {
        let {
          line: n,
          event: i
        } = s;
        if (!(n instanceof U) || !n.uiNode)
          return !0;
        const l = getComputedStyle(n.domNode).direction === "rtl";
        return l && i.key !== "ArrowRight" || !l && i.key !== "ArrowLeft" ? !0 : (this.quill.setSelection(e.index - 1, e.length + (i.shiftKey ? 1 : 0), f.sources.USER), !1);
      }
    });
  }
  handleNavigationShortcuts() {
    this.quill.root.addEventListener("keydown", (e) => {
      !e.defaultPrevented && fu(e) && this.ensureListeningToSelectionChange();
    });
  }
  /**
   * We only listen to the `selectionchange` event when
   * there is an intention of moving the caret to the beginning using shortcuts.
   * This is primarily implemented to prevent infinite loops, as we are changing
   * the selection within the handler of a `selectionchange` event.
   */
  ensureListeningToSelectionChange() {
    if (this.selectionChangeDeadline = Date.now() + hu, this.isListening)
      return;
    this.isListening = !0;
    const e = () => {
      this.isListening = !1, Date.now() <= this.selectionChangeDeadline && this.handleSelectionChange();
    };
    document.addEventListener("selectionchange", e, {
      once: !0
    });
  }
  handleSelectionChange() {
    const e = document.getSelection();
    if (!e)
      return;
    const s = e.getRangeAt(0);
    if (s.collapsed !== !0 || s.startOffset !== 0)
      return;
    const n = this.quill.scroll.find(s.startContainer);
    if (!(n instanceof U) || !n.uiNode)
      return;
    const i = document.createRange();
    i.setStartAfter(n.uiNode), i.setEndAfter(n.uiNode), e.removeAllRanges(), e.addRange(i);
  }
}
f.register({
  "blots/block": L,
  "blots/block/embed": B,
  "blots/break": H,
  "blots/container": bt,
  "blots/cursor": It,
  "blots/embed": fs,
  "blots/inline": X,
  "blots/scroll": qt,
  "blots/text": j,
  "modules/clipboard": an,
  "modules/history": un,
  "modules/keyboard": Ne,
  "modules/uploader": hn,
  "modules/input": au,
  "modules/uiNode": du
});
class gu extends F {
  add(t, e) {
    let s = 0;
    if (e === "+1" || e === "-1") {
      const n = this.value(t) || 0;
      s = e === "+1" ? n + 1 : n - 1;
    } else
      typeof e == "number" && (s = e);
    return s === 0 ? (this.remove(t), !0) : super.add(t, s.toString());
  }
  canAdd(t, e) {
    return super.canAdd(t, e) || super.canAdd(t, parseInt(e, 10));
  }
  value(t) {
    return parseInt(super.value(t), 10) || void 0;
  }
}
const pu = new gu("indent", "ql-indent", {
  scope: N.BLOCK,
  // @ts-expect-error
  whitelist: [1, 2, 3, 4, 5, 6, 7, 8]
});
class Xe extends L {
}
p(Xe, "blotName", "blockquote"), p(Xe, "tagName", "blockquote");
class Ye extends L {
  static formats(t) {
    return this.tagName.indexOf(t.tagName) + 1;
  }
}
p(Ye, "blotName", "header"), p(Ye, "tagName", ["H1", "H2", "H3", "H4", "H5", "H6"]);
class Jt extends bt {
}
Jt.blotName = "list-container";
Jt.tagName = "OL";
class Qt extends L {
  static create(t) {
    const e = super.create();
    return e.setAttribute("data-list", t), e;
  }
  static formats(t) {
    return t.getAttribute("data-list") || void 0;
  }
  static register() {
    f.register(Jt);
  }
  constructor(t, e) {
    super(t, e);
    const s = e.ownerDocument.createElement("span"), n = (i) => {
      if (!t.isEnabled())
        return;
      const l = this.statics.formats(e, t);
      l === "checked" ? (this.format("list", "unchecked"), i.preventDefault()) : l === "unchecked" && (this.format("list", "checked"), i.preventDefault());
    };
    s.addEventListener("mousedown", n), s.addEventListener("touchstart", n), this.attachUI(s);
  }
  format(t, e) {
    t === this.statics.blotName && e ? this.domNode.setAttribute("data-list", e) : super.format(t, e);
  }
}
Qt.blotName = "list";
Qt.tagName = "LI";
Jt.allowedChildren = [Qt];
Qt.requiredContainer = Jt;
class Zt extends X {
  static create() {
    return super.create();
  }
  static formats() {
    return !0;
  }
  optimize(t) {
    super.optimize(t), this.domNode.tagName !== this.statics.tagName[0] && this.replaceWith(this.statics.blotName);
  }
}
p(Zt, "blotName", "bold"), p(Zt, "tagName", ["STRONG", "B"]);
class Je extends Zt {
}
p(Je, "blotName", "italic"), p(Je, "tagName", ["EM", "I"]);
class lt extends X {
  static create(t) {
    const e = super.create(t);
    return e.setAttribute("href", this.sanitize(t)), e.setAttribute("rel", "noopener noreferrer"), e.setAttribute("target", "_blank"), e;
  }
  static formats(t) {
    return t.getAttribute("href");
  }
  static sanitize(t) {
    return fn(t, this.PROTOCOL_WHITELIST) ? t : this.SANITIZED_URL;
  }
  format(t, e) {
    t !== this.statics.blotName || !e ? super.format(t, e) : this.domNode.setAttribute("href", this.constructor.sanitize(e));
  }
}
p(lt, "blotName", "link"), p(lt, "tagName", "A"), p(lt, "SANITIZED_URL", "about:blank"), p(lt, "PROTOCOL_WHITELIST", ["http", "https", "mailto", "tel", "sms"]);
function fn(r, t) {
  const e = document.createElement("a");
  e.href = r;
  const s = e.href.slice(0, e.href.indexOf(":"));
  return t.indexOf(s) > -1;
}
class Qe extends X {
  static create(t) {
    return t === "super" ? document.createElement("sup") : t === "sub" ? document.createElement("sub") : super.create(t);
  }
  static formats(t) {
    if (t.tagName === "SUB")
      return "sub";
    if (t.tagName === "SUP")
      return "super";
  }
}
p(Qe, "blotName", "script"), p(Qe, "tagName", ["SUB", "SUP"]);
class ts extends Zt {
}
p(ts, "blotName", "strike"), p(ts, "tagName", ["S", "STRIKE"]);
class es extends X {
}
p(es, "blotName", "underline"), p(es, "tagName", "U");
class ae extends fs {
  static create(t) {
    if (window.katex == null)
      throw new Error("Formula module requires KaTeX.");
    const e = super.create(t);
    return typeof t == "string" && (window.katex.render(t, e, {
      throwOnError: !1,
      errorColor: "#f00"
    }), e.setAttribute("data-value", t)), e;
  }
  static value(t) {
    return t.getAttribute("data-value");
  }
  html() {
    const {
      formula: t
    } = this.value();
    return `<span>${t}</span>`;
  }
}
p(ae, "blotName", "formula"), p(ae, "className", "ql-formula"), p(ae, "tagName", "SPAN");
const ur = ["alt", "height", "width"];
class ss extends O {
  static create(t) {
    const e = super.create(t);
    return typeof t == "string" && e.setAttribute("src", this.sanitize(t)), e;
  }
  static formats(t) {
    return ur.reduce((e, s) => (t.hasAttribute(s) && (e[s] = t.getAttribute(s)), e), {});
  }
  static match(t) {
    return /\.(jpe?g|gif|png)$/.test(t) || /^data:image\/.+;base64/.test(t);
  }
  static sanitize(t) {
    return fn(t, ["http", "https", "data"]) ? t : "//:0";
  }
  static value(t) {
    return t.getAttribute("src");
  }
  format(t, e) {
    ur.indexOf(t) > -1 ? e ? this.domNode.setAttribute(t, e) : this.domNode.removeAttribute(t) : super.format(t, e);
  }
}
p(ss, "blotName", "image"), p(ss, "tagName", "IMG");
const hr = ["height", "width"];
class ce extends B {
  static create(t) {
    const e = super.create(t);
    return e.setAttribute("frameborder", "0"), e.setAttribute("allowfullscreen", "true"), e.setAttribute("src", this.sanitize(t)), e;
  }
  static formats(t) {
    return hr.reduce((e, s) => (t.hasAttribute(s) && (e[s] = t.getAttribute(s)), e), {});
  }
  static sanitize(t) {
    return lt.sanitize(t);
  }
  static value(t) {
    return t.getAttribute("src");
  }
  format(t, e) {
    hr.indexOf(t) > -1 ? e ? this.domNode.setAttribute(t, e) : this.domNode.removeAttribute(t) : super.format(t, e);
  }
  html() {
    const {
      video: t
    } = this.value();
    return `<a href="${t}">${t}</a>`;
  }
}
p(ce, "blotName", "video"), p(ce, "className", "ql-video"), p(ce, "tagName", "IFRAME");
const $t = new F("code-token", "hljs", {
  scope: N.INLINE
});
class tt extends X {
  static formats(t, e) {
    for (; t != null && t !== e.domNode; ) {
      if (t.classList && t.classList.contains(C.className))
        return super.formats(t, e);
      t = t.parentNode;
    }
  }
  constructor(t, e, s) {
    super(t, e, s), $t.add(this.domNode, s);
  }
  format(t, e) {
    t !== tt.blotName ? super.format(t, e) : e ? $t.add(this.domNode, e) : ($t.remove(this.domNode), this.domNode.classList.remove(this.statics.className));
  }
  optimize() {
    super.optimize(...arguments), $t.value(this.domNode) || this.unwrap();
  }
}
tt.blotName = "code-token";
tt.className = "ql-token";
class R extends C {
  static create(t) {
    const e = super.create(t);
    return typeof t == "string" && e.setAttribute("data-language", t), e;
  }
  static formats(t) {
    return t.getAttribute("data-language") || "plain";
  }
  static register() {
  }
  // Syntax module will register
  format(t, e) {
    t === this.statics.blotName && e ? this.domNode.setAttribute("data-language", e) : super.format(t, e);
  }
  replaceWith(t, e) {
    return this.formatAt(0, this.length(), tt.blotName, !1), super.replaceWith(t, e);
  }
}
class Ut extends yt {
  attach() {
    super.attach(), this.forceNext = !1, this.scroll.emitMount(this);
  }
  format(t, e) {
    t === R.blotName && (this.forceNext = !0, this.children.forEach((s) => {
      s.format(t, e);
    }));
  }
  formatAt(t, e, s, n) {
    s === R.blotName && (this.forceNext = !0), super.formatAt(t, e, s, n);
  }
  highlight(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1;
    if (this.children.head == null)
      return;
    const n = `${Array.from(this.domNode.childNodes).filter((l) => l !== this.uiNode).map((l) => l.textContent).join(`
`)}
`, i = R.formats(this.children.head.domNode);
    if (e || this.forceNext || this.cachedText !== n) {
      if (n.trim().length > 0 || this.cachedText == null) {
        const l = this.children.reduce((a, c) => a.concat(Gr(c, !1)), new v()), o = t(n, i);
        l.diff(o).reduce((a, c) => {
          let {
            retain: u,
            attributes: h
          } = c;
          return u ? (h && Object.keys(h).forEach((d) => {
            [R.blotName, tt.blotName].includes(d) && this.formatAt(a, u, d, h[d]);
          }), a + u) : a;
        }, 0);
      }
      this.cachedText = n, this.forceNext = !1;
    }
  }
  html(t, e) {
    const [s] = this.children.find(t);
    return `<pre data-language="${s ? R.formats(s.domNode) : "plain"}">
${ve(this.code(t, e))}
</pre>`;
  }
  optimize(t) {
    if (super.optimize(t), this.parent != null && this.children.head != null && this.uiNode != null) {
      const e = R.formats(this.children.head.domNode);
      e !== this.uiNode.value && (this.uiNode.value = e);
    }
  }
}
Ut.allowedChildren = [R];
R.requiredContainer = Ut;
R.allowedChildren = [tt, It, j, H];
const mu = (r, t, e) => {
  if (typeof r.versionString == "string") {
    const s = r.versionString.split(".")[0];
    if (parseInt(s, 10) >= 11)
      return r.highlight(e, {
        language: t
      }).value;
  }
  return r.highlight(t, e).value;
};
class dn extends z {
  static register() {
    f.register(tt, !0), f.register(R, !0), f.register(Ut, !0);
  }
  constructor(t, e) {
    if (super(t, e), this.options.hljs == null)
      throw new Error("Syntax module requires highlight.js. Please include the library on the page before Quill.");
    this.languages = this.options.languages.reduce((s, n) => {
      let {
        key: i
      } = n;
      return s[i] = !0, s;
    }, {}), this.highlightBlot = this.highlightBlot.bind(this), this.initListener(), this.initTimer();
  }
  initListener() {
    this.quill.on(f.events.SCROLL_BLOT_MOUNT, (t) => {
      if (!(t instanceof Ut))
        return;
      const e = this.quill.root.ownerDocument.createElement("select");
      this.options.languages.forEach((s) => {
        let {
          key: n,
          label: i
        } = s;
        const l = e.ownerDocument.createElement("option");
        l.textContent = i, l.setAttribute("value", n), e.appendChild(l);
      }), e.addEventListener("change", () => {
        t.format(R.blotName, e.value), this.quill.root.focus(), this.highlight(t, !0);
      }), t.uiNode == null && (t.attachUI(e), t.children.head && (e.value = R.formats(t.children.head.domNode)));
    });
  }
  initTimer() {
    let t = null;
    this.quill.on(f.events.SCROLL_OPTIMIZE, () => {
      t && clearTimeout(t), t = setTimeout(() => {
        this.highlight(), t = null;
      }, this.options.interval);
    });
  }
  highlight() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : null, e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1;
    if (this.quill.selection.composing)
      return;
    this.quill.update(f.sources.USER);
    const s = this.quill.getSelection();
    (t == null ? this.quill.scroll.descendants(Ut) : [t]).forEach((i) => {
      i.highlight(this.highlightBlot, e);
    }), this.quill.update(f.sources.SILENT), s != null && this.quill.setSelection(s, f.sources.SILENT);
  }
  highlightBlot(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : "plain";
    if (e = this.languages[e] ? e : "plain", e === "plain")
      return ve(t).split(`
`).reduce((n, i, l) => (l !== 0 && n.insert(`
`, {
        [C.blotName]: e
      }), n.insert(i)), new v());
    const s = this.quill.root.ownerDocument.createElement("div");
    return s.classList.add(C.className), s.innerHTML = mu(this.options.hljs, e, t), vs(this.quill.scroll, s, [(n, i) => {
      const l = $t.value(n);
      return l ? i.compose(new v().retain(i.length(), {
        [tt.blotName]: l
      })) : i;
    }], [(n, i) => n.data.split(`
`).reduce((l, o, a) => (a !== 0 && l.insert(`
`, {
      [C.blotName]: e
    }), l.insert(o)), i)], /* @__PURE__ */ new WeakMap());
  }
}
dn.DEFAULTS = {
  hljs: window.hljs,
  interval: 1e3,
  languages: [{
    key: "plain",
    label: "Plain"
  }, {
    key: "bash",
    label: "Bash"
  }, {
    key: "cpp",
    label: "C++"
  }, {
    key: "cs",
    label: "C#"
  }, {
    key: "css",
    label: "CSS"
  }, {
    key: "diff",
    label: "Diff"
  }, {
    key: "xml",
    label: "HTML/XML"
  }, {
    key: "java",
    label: "Java"
  }, {
    key: "javascript",
    label: "JavaScript"
  }, {
    key: "markdown",
    label: "Markdown"
  }, {
    key: "php",
    label: "PHP"
  }, {
    key: "python",
    label: "Python"
  }, {
    key: "ruby",
    label: "Ruby"
  }, {
    key: "sql",
    label: "SQL"
  }]
};
const Ft = class Ft extends L {
  static create(t) {
    const e = super.create();
    return t ? e.setAttribute("data-row", t) : e.setAttribute("data-row", Ns()), e;
  }
  static formats(t) {
    if (t.hasAttribute("data-row"))
      return t.getAttribute("data-row");
  }
  cellOffset() {
    return this.parent ? this.parent.children.indexOf(this) : -1;
  }
  format(t, e) {
    t === Ft.blotName && e ? this.domNode.setAttribute("data-row", e) : super.format(t, e);
  }
  row() {
    return this.parent;
  }
  rowOffset() {
    return this.row() ? this.row().rowOffset() : -1;
  }
  table() {
    return this.row() && this.row().table();
  }
};
p(Ft, "blotName", "table"), p(Ft, "tagName", "TD");
let $ = Ft;
class et extends bt {
  checkMerge() {
    if (super.checkMerge() && this.next.children.head != null) {
      const t = this.children.head.formats(), e = this.children.tail.formats(), s = this.next.children.head.formats(), n = this.next.children.tail.formats();
      return t.table === e.table && t.table === s.table && t.table === n.table;
    }
    return !1;
  }
  optimize(t) {
    super.optimize(t), this.children.forEach((e) => {
      if (e.next == null)
        return;
      const s = e.formats(), n = e.next.formats();
      if (s.table !== n.table) {
        const i = this.splitAfter(e);
        i && i.optimize(), this.prev && this.prev.optimize();
      }
    });
  }
  rowOffset() {
    return this.parent ? this.parent.children.indexOf(this) : -1;
  }
  table() {
    return this.parent && this.parent.parent;
  }
}
p(et, "blotName", "table-row"), p(et, "tagName", "TR");
class Z extends bt {
}
p(Z, "blotName", "table-body"), p(Z, "tagName", "TBODY");
class Bt extends bt {
  balanceCells() {
    const t = this.descendants(et), e = t.reduce((s, n) => Math.max(n.children.length, s), 0);
    t.forEach((s) => {
      new Array(e - s.children.length).fill(0).forEach(() => {
        let n;
        s.children.head != null && (n = $.formats(s.children.head.domNode));
        const i = this.scroll.create($.blotName, n);
        s.appendChild(i), i.optimize();
      });
    });
  }
  cells(t) {
    return this.rows().map((e) => e.children.at(t));
  }
  deleteColumn(t) {
    const [e] = this.descendant(Z);
    e == null || e.children.head == null || e.children.forEach((s) => {
      const n = s.children.at(t);
      n != null && n.remove();
    });
  }
  insertColumn(t) {
    const [e] = this.descendant(Z);
    e == null || e.children.head == null || e.children.forEach((s) => {
      const n = s.children.at(t), i = $.formats(s.children.head.domNode), l = this.scroll.create($.blotName, i);
      s.insertBefore(l, n);
    });
  }
  insertRow(t) {
    const [e] = this.descendant(Z);
    if (e == null || e.children.head == null)
      return;
    const s = Ns(), n = this.scroll.create(et.blotName);
    e.children.head.children.forEach(() => {
      const l = this.scroll.create($.blotName, s);
      n.appendChild(l);
    });
    const i = e.children.at(t);
    e.insertBefore(n, i);
  }
  rows() {
    const t = this.children.head;
    return t == null ? [] : t.children.map((e) => e);
  }
}
p(Bt, "blotName", "table-container"), p(Bt, "tagName", "TABLE");
Bt.allowedChildren = [Z];
Z.requiredContainer = Bt;
Z.allowedChildren = [et];
et.requiredContainer = Z;
et.allowedChildren = [$];
$.requiredContainer = et;
function Ns() {
  return `row-${Math.random().toString(36).slice(2, 6)}`;
}
class bu extends z {
  static register() {
    f.register($), f.register(et), f.register(Z), f.register(Bt);
  }
  constructor() {
    super(...arguments), this.listenBalanceCells();
  }
  balanceTables() {
    this.quill.scroll.descendants(Bt).forEach((t) => {
      t.balanceCells();
    });
  }
  deleteColumn() {
    const [t, , e] = this.getTable();
    e != null && (t.deleteColumn(e.cellOffset()), this.quill.update(f.sources.USER));
  }
  deleteRow() {
    const [, t] = this.getTable();
    t != null && (t.remove(), this.quill.update(f.sources.USER));
  }
  deleteTable() {
    const [t] = this.getTable();
    if (t == null)
      return;
    const e = t.offset();
    t.remove(), this.quill.update(f.sources.USER), this.quill.setSelection(e, f.sources.SILENT);
  }
  getTable() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : this.quill.getSelection();
    if (t == null)
      return [null, null, null, -1];
    const [e, s] = this.quill.getLine(t.index);
    if (e == null || e.statics.blotName !== $.blotName)
      return [null, null, null, -1];
    const n = e.parent;
    return [n.parent.parent, n, e, s];
  }
  insertColumn(t) {
    const e = this.quill.getSelection();
    if (!e)
      return;
    const [s, n, i] = this.getTable(e);
    if (i == null)
      return;
    const l = i.cellOffset();
    s.insertColumn(l + t), this.quill.update(f.sources.USER);
    let o = n.rowOffset();
    t === 0 && (o += 1), this.quill.setSelection(e.index + o, e.length, f.sources.SILENT);
  }
  insertColumnLeft() {
    this.insertColumn(0);
  }
  insertColumnRight() {
    this.insertColumn(1);
  }
  insertRow(t) {
    const e = this.quill.getSelection();
    if (!e)
      return;
    const [s, n, i] = this.getTable(e);
    if (i == null)
      return;
    const l = n.rowOffset();
    s.insertRow(l + t), this.quill.update(f.sources.USER), t > 0 ? this.quill.setSelection(e, f.sources.SILENT) : this.quill.setSelection(e.index + n.children.length, e.length, f.sources.SILENT);
  }
  insertRowAbove() {
    this.insertRow(0);
  }
  insertRowBelow() {
    this.insertRow(1);
  }
  insertTable(t, e) {
    const s = this.quill.getSelection();
    if (s == null)
      return;
    const n = new Array(t).fill(0).reduce((i) => {
      const l = new Array(e).fill(`
`).join("");
      return i.insert(l, {
        table: Ns()
      });
    }, new v().retain(s.index));
    this.quill.updateContents(n, f.sources.USER), this.quill.setSelection(s.index, f.sources.SILENT), this.balanceTables();
  }
  listenBalanceCells() {
    this.quill.on(f.events.SCROLL_OPTIMIZE, (t) => {
      t.some((e) => ["TD", "TR", "TBODY", "TABLE"].includes(e.target.tagName) ? (this.quill.once(f.events.TEXT_CHANGE, (s, n, i) => {
        i === f.sources.USER && this.balanceTables();
      }), !0) : !1);
    });
  }
}
const fr = rt("quill:toolbar");
class Es extends z {
  constructor(t, e) {
    var s, n;
    if (super(t, e), Array.isArray(this.options.container)) {
      const i = document.createElement("div");
      i.setAttribute("role", "toolbar"), yu(i, this.options.container), (n = (s = t.container) == null ? void 0 : s.parentNode) == null || n.insertBefore(i, t.container), this.container = i;
    } else
      typeof this.options.container == "string" ? this.container = document.querySelector(this.options.container) : this.container = this.options.container;
    if (!(this.container instanceof HTMLElement)) {
      fr.error("Container required for toolbar", this.options);
      return;
    }
    this.container.classList.add("ql-toolbar"), this.controls = [], this.handlers = {}, this.options.handlers && Object.keys(this.options.handlers).forEach((i) => {
      var o;
      const l = (o = this.options.handlers) == null ? void 0 : o[i];
      l && this.addHandler(i, l);
    }), Array.from(this.container.querySelectorAll("button, select")).forEach((i) => {
      this.attach(i);
    }), this.quill.on(f.events.EDITOR_CHANGE, () => {
      const [i] = this.quill.selection.getRange();
      this.update(i);
    });
  }
  addHandler(t, e) {
    this.handlers[t] = e;
  }
  attach(t) {
    let e = Array.from(t.classList).find((n) => n.indexOf("ql-") === 0);
    if (!e)
      return;
    if (e = e.slice(3), t.tagName === "BUTTON" && t.setAttribute("type", "button"), this.handlers[e] == null && this.quill.scroll.query(e) == null) {
      fr.warn("ignoring attaching to nonexistent format", e, t);
      return;
    }
    const s = t.tagName === "SELECT" ? "change" : "click";
    t.addEventListener(s, (n) => {
      let i;
      if (t.tagName === "SELECT") {
        if (t.selectedIndex < 0)
          return;
        const o = t.options[t.selectedIndex];
        o.hasAttribute("selected") ? i = !1 : i = o.value || !1;
      } else
        t.classList.contains("ql-active") ? i = !1 : i = t.value || !t.hasAttribute("value"), n.preventDefault();
      this.quill.focus();
      const [l] = this.quill.selection.getRange();
      if (this.handlers[e] != null)
        this.handlers[e].call(this, i);
      else if (
        // @ts-expect-error
        this.quill.scroll.query(e).prototype instanceof O
      ) {
        if (i = prompt(`Enter ${e}`), !i)
          return;
        this.quill.updateContents(new v().retain(l.index).delete(l.length).insert({
          [e]: i
        }), f.sources.USER);
      } else
        this.quill.format(e, i, f.sources.USER);
      this.update(l);
    }), this.controls.push([e, t]);
  }
  update(t) {
    const e = t == null ? {} : this.quill.getFormat(t);
    this.controls.forEach((s) => {
      const [n, i] = s;
      if (i.tagName === "SELECT") {
        let l = null;
        if (t == null)
          l = null;
        else if (e[n] == null)
          l = i.querySelector("option[selected]");
        else if (!Array.isArray(e[n])) {
          let o = e[n];
          typeof o == "string" && (o = o.replace(/"/g, '\\"')), l = i.querySelector(`option[value="${o}"]`);
        }
        l == null ? (i.value = "", i.selectedIndex = -1) : l.selected = !0;
      } else if (t == null)
        i.classList.remove("ql-active"), i.setAttribute("aria-pressed", "false");
      else if (i.hasAttribute("value")) {
        const l = e[n], o = l === i.getAttribute("value") || l != null && l.toString() === i.getAttribute("value") || l == null && !i.getAttribute("value");
        i.classList.toggle("ql-active", o), i.setAttribute("aria-pressed", o.toString());
      } else {
        const l = e[n] != null;
        i.classList.toggle("ql-active", l), i.setAttribute("aria-pressed", l.toString());
      }
    });
  }
}
Es.DEFAULTS = {};
function dr(r, t, e) {
  const s = document.createElement("button");
  s.setAttribute("type", "button"), s.classList.add(`ql-${t}`), s.setAttribute("aria-pressed", "false"), e != null ? (s.value = e, s.setAttribute("aria-label", `${t}: ${e}`)) : s.setAttribute("aria-label", t), r.appendChild(s);
}
function yu(r, t) {
  Array.isArray(t[0]) || (t = [t]), t.forEach((e) => {
    const s = document.createElement("span");
    s.classList.add("ql-formats"), e.forEach((n) => {
      if (typeof n == "string")
        dr(s, n);
      else {
        const i = Object.keys(n)[0], l = n[i];
        Array.isArray(l) ? vu(s, i, l) : dr(s, i, l);
      }
    }), r.appendChild(s);
  });
}
function vu(r, t, e) {
  const s = document.createElement("select");
  s.classList.add(`ql-${t}`), e.forEach((n) => {
    const i = document.createElement("option");
    n !== !1 ? i.setAttribute("value", String(n)) : i.setAttribute("selected", "selected"), s.appendChild(i);
  }), r.appendChild(s);
}
Es.DEFAULTS = {
  container: null,
  handlers: {
    clean() {
      const r = this.quill.getSelection();
      if (r != null)
        if (r.length === 0) {
          const t = this.quill.getFormat();
          Object.keys(t).forEach((e) => {
            this.quill.scroll.query(e, N.INLINE) != null && this.quill.format(e, !1, f.sources.USER);
          });
        } else
          this.quill.removeFormat(r.index, r.length, f.sources.USER);
    },
    direction(r) {
      const {
        align: t
      } = this.quill.getFormat();
      r === "rtl" && t == null ? this.quill.format("align", "right", f.sources.USER) : !r && t === "right" && this.quill.format("align", !1, f.sources.USER), this.quill.format("direction", r, f.sources.USER);
    },
    indent(r) {
      const t = this.quill.getSelection(), e = this.quill.getFormat(t), s = parseInt(e.indent || 0, 10);
      if (r === "+1" || r === "-1") {
        let n = r === "+1" ? 1 : -1;
        e.direction === "rtl" && (n *= -1), this.quill.format("indent", s + n, f.sources.USER);
      }
    },
    link(r) {
      r === !0 && (r = prompt("Enter link URL:")), this.quill.format("link", r, f.sources.USER);
    },
    list(r) {
      const t = this.quill.getSelection(), e = this.quill.getFormat(t);
      r === "check" ? e.list === "checked" || e.list === "unchecked" ? this.quill.format("list", !1, f.sources.USER) : this.quill.format("list", "unchecked", f.sources.USER) : this.quill.format("list", r, f.sources.USER);
    }
  }
};
const Nu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="3" x2="15" y1="9" y2="9"/><line class="ql-stroke" x1="3" x2="13" y1="14" y2="14"/><line class="ql-stroke" x1="3" x2="9" y1="4" y2="4"/></svg>', Eu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="15" x2="3" y1="9" y2="9"/><line class="ql-stroke" x1="14" x2="4" y1="14" y2="14"/><line class="ql-stroke" x1="12" x2="6" y1="4" y2="4"/></svg>', xu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="15" x2="3" y1="9" y2="9"/><line class="ql-stroke" x1="15" x2="5" y1="14" y2="14"/><line class="ql-stroke" x1="15" x2="9" y1="4" y2="4"/></svg>', Au = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="15" x2="3" y1="9" y2="9"/><line class="ql-stroke" x1="15" x2="3" y1="14" y2="14"/><line class="ql-stroke" x1="15" x2="3" y1="4" y2="4"/></svg>', wu = '<svg viewbox="0 0 18 18"><g class="ql-fill ql-color-label"><polygon points="6 6.868 6 6 5 6 5 7 5.942 7 6 6.868"/><rect height="1" width="1" x="4" y="4"/><polygon points="6.817 5 6 5 6 6 6.38 6 6.817 5"/><rect height="1" width="1" x="2" y="6"/><rect height="1" width="1" x="3" y="5"/><rect height="1" width="1" x="4" y="7"/><polygon points="4 11.439 4 11 3 11 3 12 3.755 12 4 11.439"/><rect height="1" width="1" x="2" y="12"/><rect height="1" width="1" x="2" y="9"/><rect height="1" width="1" x="2" y="15"/><polygon points="4.63 10 4 10 4 11 4.192 11 4.63 10"/><rect height="1" width="1" x="3" y="8"/><path d="M10.832,4.2L11,4.582V4H10.708A1.948,1.948,0,0,1,10.832,4.2Z"/><path d="M7,4.582L7.168,4.2A1.929,1.929,0,0,1,7.292,4H7V4.582Z"/><path d="M8,13H7.683l-0.351.8a1.933,1.933,0,0,1-.124.2H8V13Z"/><rect height="1" width="1" x="12" y="2"/><rect height="1" width="1" x="11" y="3"/><path d="M9,3H8V3.282A1.985,1.985,0,0,1,9,3Z"/><rect height="1" width="1" x="2" y="3"/><rect height="1" width="1" x="6" y="2"/><rect height="1" width="1" x="3" y="2"/><rect height="1" width="1" x="5" y="3"/><rect height="1" width="1" x="9" y="2"/><rect height="1" width="1" x="15" y="14"/><polygon points="13.447 10.174 13.469 10.225 13.472 10.232 13.808 11 14 11 14 10 13.37 10 13.447 10.174"/><rect height="1" width="1" x="13" y="7"/><rect height="1" width="1" x="15" y="5"/><rect height="1" width="1" x="14" y="6"/><rect height="1" width="1" x="15" y="8"/><rect height="1" width="1" x="14" y="9"/><path d="M3.775,14H3v1H4V14.314A1.97,1.97,0,0,1,3.775,14Z"/><rect height="1" width="1" x="14" y="3"/><polygon points="12 6.868 12 6 11.62 6 12 6.868"/><rect height="1" width="1" x="15" y="2"/><rect height="1" width="1" x="12" y="5"/><rect height="1" width="1" x="13" y="4"/><polygon points="12.933 9 13 9 13 8 12.495 8 12.933 9"/><rect height="1" width="1" x="9" y="14"/><rect height="1" width="1" x="8" y="15"/><path d="M6,14.926V15H7V14.316A1.993,1.993,0,0,1,6,14.926Z"/><rect height="1" width="1" x="5" y="15"/><path d="M10.668,13.8L10.317,13H10v1h0.792A1.947,1.947,0,0,1,10.668,13.8Z"/><rect height="1" width="1" x="11" y="15"/><path d="M14.332,12.2a1.99,1.99,0,0,1,.166.8H15V12H14.245Z"/><rect height="1" width="1" x="14" y="15"/><rect height="1" width="1" x="15" y="11"/></g><polyline class="ql-stroke" points="5.5 13 9 5 12.5 13"/><line class="ql-stroke" x1="11.63" x2="6.38" y1="11" y2="11"/></svg>', Tu = '<svg viewbox="0 0 18 18"><rect class="ql-fill ql-stroke" height="3" width="3" x="4" y="5"/><rect class="ql-fill ql-stroke" height="3" width="3" x="11" y="5"/><path class="ql-even ql-fill ql-stroke" d="M7,8c0,4.031-3,5-3,5"/><path class="ql-even ql-fill ql-stroke" d="M14,8c0,4.031-3,5-3,5"/></svg>', qu = '<svg viewbox="0 0 18 18"><path class="ql-stroke" d="M5,4H9.5A2.5,2.5,0,0,1,12,6.5v0A2.5,2.5,0,0,1,9.5,9H5A0,0,0,0,1,5,9V4A0,0,0,0,1,5,4Z"/><path class="ql-stroke" d="M5,9h5.5A2.5,2.5,0,0,1,13,11.5v0A2.5,2.5,0,0,1,10.5,14H5a0,0,0,0,1,0,0V9A0,0,0,0,1,5,9Z"/></svg>', Lu = '<svg class="" viewbox="0 0 18 18"><line class="ql-stroke" x1="5" x2="13" y1="3" y2="3"/><line class="ql-stroke" x1="6" x2="9.35" y1="12" y2="3"/><line class="ql-stroke" x1="11" x2="15" y1="11" y2="15"/><line class="ql-stroke" x1="15" x2="11" y1="11" y2="15"/><rect class="ql-fill" height="1" rx="0.5" ry="0.5" width="7" x="2" y="14"/></svg>', gr = '<svg viewbox="0 0 18 18"><polyline class="ql-even ql-stroke" points="5 7 3 9 5 11"/><polyline class="ql-even ql-stroke" points="13 7 15 9 13 11"/><line class="ql-stroke" x1="10" x2="8" y1="5" y2="13"/></svg>', Su = '<svg viewbox="0 0 18 18"><line class="ql-color-label ql-stroke ql-transparent" x1="3" x2="15" y1="15" y2="15"/><polyline class="ql-stroke" points="5.5 11 9 3 12.5 11"/><line class="ql-stroke" x1="11.63" x2="6.38" y1="9" y2="9"/></svg>', Cu = '<svg viewbox="0 0 18 18"><polygon class="ql-stroke ql-fill" points="3 11 5 9 3 7 3 11"/><line class="ql-stroke ql-fill" x1="15" x2="11" y1="4" y2="4"/><path class="ql-fill" d="M11,3a3,3,0,0,0,0,6h1V3H11Z"/><rect class="ql-fill" height="11" width="1" x="11" y="4"/><rect class="ql-fill" height="11" width="1" x="13" y="4"/></svg>', Ou = '<svg viewbox="0 0 18 18"><polygon class="ql-stroke ql-fill" points="15 12 13 10 15 8 15 12"/><line class="ql-stroke ql-fill" x1="9" x2="5" y1="4" y2="4"/><path class="ql-fill" d="M5,3A3,3,0,0,0,5,9H6V3H5Z"/><rect class="ql-fill" height="11" width="1" x="5" y="4"/><rect class="ql-fill" height="11" width="1" x="7" y="4"/></svg>', ku = '<svg viewbox="0 0 18 18"><path class="ql-fill" d="M11.759,2.482a2.561,2.561,0,0,0-3.53.607A7.656,7.656,0,0,0,6.8,6.2C6.109,9.188,5.275,14.677,4.15,14.927a1.545,1.545,0,0,0-1.3-.933A0.922,0.922,0,0,0,2,15.036S1.954,16,4.119,16s3.091-2.691,3.7-5.553c0.177-.826.36-1.726,0.554-2.6L8.775,6.2c0.381-1.421.807-2.521,1.306-2.676a1.014,1.014,0,0,0,1.02.56A0.966,0.966,0,0,0,11.759,2.482Z"/><rect class="ql-fill" height="1.6" rx="0.8" ry="0.8" width="5" x="5.15" y="6.2"/><path class="ql-fill" d="M13.663,12.027a1.662,1.662,0,0,1,.266-0.276q0.193,0.069.456,0.138a2.1,2.1,0,0,0,.535.069,1.075,1.075,0,0,0,.767-0.3,1.044,1.044,0,0,0,.314-0.8,0.84,0.84,0,0,0-.238-0.619,0.8,0.8,0,0,0-.594-0.239,1.154,1.154,0,0,0-.781.3,4.607,4.607,0,0,0-.781,1q-0.091.15-.218,0.346l-0.246.38c-0.068-.288-0.137-0.582-0.212-0.885-0.459-1.847-2.494-.984-2.941-0.8-0.482.2-.353,0.647-0.094,0.529a0.869,0.869,0,0,1,1.281.585c0.217,0.751.377,1.436,0.527,2.038a5.688,5.688,0,0,1-.362.467,2.69,2.69,0,0,1-.264.271q-0.221-.08-0.471-0.147a2.029,2.029,0,0,0-.522-0.066,1.079,1.079,0,0,0-.768.3A1.058,1.058,0,0,0,9,15.131a0.82,0.82,0,0,0,.832.852,1.134,1.134,0,0,0,.787-0.3,5.11,5.11,0,0,0,.776-0.993q0.141-.219.215-0.34c0.046-.076.122-0.194,0.223-0.346a2.786,2.786,0,0,0,.918,1.726,2.582,2.582,0,0,0,2.376-.185c0.317-.181.212-0.565,0-0.494A0.807,0.807,0,0,1,14.176,15a5.159,5.159,0,0,1-.913-2.446l0,0Q13.487,12.24,13.663,12.027Z"/></svg>', Iu = '<svg viewBox="0 0 18 18"><path class="ql-fill" d="M10,4V14a1,1,0,0,1-2,0V10H3v4a1,1,0,0,1-2,0V4A1,1,0,0,1,3,4V8H8V4a1,1,0,0,1,2,0Zm6.06787,9.209H14.98975V7.59863a.54085.54085,0,0,0-.605-.60547h-.62744a1.01119,1.01119,0,0,0-.748.29688L11.645,8.56641a.5435.5435,0,0,0-.022.8584l.28613.30762a.53861.53861,0,0,0,.84717.0332l.09912-.08789a1.2137,1.2137,0,0,0,.2417-.35254h.02246s-.01123.30859-.01123.60547V13.209H12.041a.54085.54085,0,0,0-.605.60547v.43945a.54085.54085,0,0,0,.605.60547h4.02686a.54085.54085,0,0,0,.605-.60547v-.43945A.54085.54085,0,0,0,16.06787,13.209Z"/></svg>', Ru = '<svg viewBox="0 0 18 18"><path class="ql-fill" d="M16.73975,13.81445v.43945a.54085.54085,0,0,1-.605.60547H11.855a.58392.58392,0,0,1-.64893-.60547V14.0127c0-2.90527,3.39941-3.42187,3.39941-4.55469a.77675.77675,0,0,0-.84717-.78125,1.17684,1.17684,0,0,0-.83594.38477c-.2749.26367-.561.374-.85791.13184l-.4292-.34082c-.30811-.24219-.38525-.51758-.1543-.81445a2.97155,2.97155,0,0,1,2.45361-1.17676,2.45393,2.45393,0,0,1,2.68408,2.40918c0,2.45312-3.1792,2.92676-3.27832,3.93848h2.79443A.54085.54085,0,0,1,16.73975,13.81445ZM9,3A.99974.99974,0,0,0,8,4V8H3V4A1,1,0,0,0,1,4V14a1,1,0,0,0,2,0V10H8v4a1,1,0,0,0,2,0V4A.99974.99974,0,0,0,9,3Z"/></svg>', Bu = '<svg viewBox="0 0 18 18"><path class="ql-fill" d="M16.65186,12.30664a2.6742,2.6742,0,0,1-2.915,2.68457,3.96592,3.96592,0,0,1-2.25537-.6709.56007.56007,0,0,1-.13232-.83594L11.64648,13c.209-.34082.48389-.36328.82471-.1543a2.32654,2.32654,0,0,0,1.12256.33008c.71484,0,1.12207-.35156,1.12207-.78125,0-.61523-.61621-.86816-1.46338-.86816H13.2085a.65159.65159,0,0,1-.68213-.41895l-.05518-.10937a.67114.67114,0,0,1,.14307-.78125l.71533-.86914a8.55289,8.55289,0,0,1,.68213-.7373V8.58887a3.93913,3.93913,0,0,1-.748.05469H11.9873a.54085.54085,0,0,1-.605-.60547V7.59863a.54085.54085,0,0,1,.605-.60547h3.75146a.53773.53773,0,0,1,.60547.59375v.17676a1.03723,1.03723,0,0,1-.27539.748L14.74854,10.0293A2.31132,2.31132,0,0,1,16.65186,12.30664ZM9,3A.99974.99974,0,0,0,8,4V8H3V4A1,1,0,0,0,1,4V14a1,1,0,0,0,2,0V10H8v4a1,1,0,0,0,2,0V4A.99974.99974,0,0,0,9,3Z"/></svg>', _u = '<svg viewBox="0 0 18 18"><path class="ql-fill" d="M10,4V14a1,1,0,0,1-2,0V10H3v4a1,1,0,0,1-2,0V4A1,1,0,0,1,3,4V8H8V4a1,1,0,0,1,2,0Zm7.05371,7.96582v.38477c0,.39648-.165.60547-.46191.60547h-.47314v1.29785a.54085.54085,0,0,1-.605.60547h-.69336a.54085.54085,0,0,1-.605-.60547V12.95605H11.333a.5412.5412,0,0,1-.60547-.60547v-.15332a1.199,1.199,0,0,1,.22021-.748l2.56348-4.05957a.7819.7819,0,0,1,.72607-.39648h1.27637a.54085.54085,0,0,1,.605.60547v3.7627h.33008A.54055.54055,0,0,1,17.05371,11.96582ZM14.28125,8.7207h-.022a4.18969,4.18969,0,0,1-.38525.81348l-1.188,1.80469v.02246h1.5293V9.60059A7.04058,7.04058,0,0,1,14.28125,8.7207Z"/></svg>', Mu = '<svg viewBox="0 0 18 18"><path class="ql-fill" d="M16.74023,12.18555a2.75131,2.75131,0,0,1-2.91553,2.80566,3.908,3.908,0,0,1-2.25537-.68164.54809.54809,0,0,1-.13184-.8252L11.73438,13c.209-.34082.48389-.36328.8252-.1543a2.23757,2.23757,0,0,0,1.1001.33008,1.01827,1.01827,0,0,0,1.1001-.96777c0-.61621-.53906-.97949-1.25439-.97949a2.15554,2.15554,0,0,0-.64893.09961,1.15209,1.15209,0,0,1-.814.01074l-.12109-.04395a.64116.64116,0,0,1-.45117-.71484l.231-3.00391a.56666.56666,0,0,1,.62744-.583H15.541a.54085.54085,0,0,1,.605.60547v.43945a.54085.54085,0,0,1-.605.60547H13.41748l-.04395.72559a1.29306,1.29306,0,0,1-.04395.30859h.022a2.39776,2.39776,0,0,1,.57227-.07715A2.53266,2.53266,0,0,1,16.74023,12.18555ZM9,3A.99974.99974,0,0,0,8,4V8H3V4A1,1,0,0,0,1,4V14a1,1,0,0,0,2,0V10H8v4a1,1,0,0,0,2,0V4A.99974.99974,0,0,0,9,3Z"/></svg>', Du = '<svg viewBox="0 0 18 18"><path class="ql-fill" d="M14.51758,9.64453a1.85627,1.85627,0,0,0-1.24316.38477H13.252a1.73532,1.73532,0,0,1,1.72754-1.4082,2.66491,2.66491,0,0,1,.5498.06641c.35254.05469.57227.01074.70508-.40723l.16406-.5166a.53393.53393,0,0,0-.373-.75977,4.83723,4.83723,0,0,0-1.17773-.14258c-2.43164,0-3.7627,2.17773-3.7627,4.43359,0,2.47559,1.60645,3.69629,3.19043,3.69629A2.70585,2.70585,0,0,0,16.96,12.19727,2.43861,2.43861,0,0,0,14.51758,9.64453Zm-.23047,3.58691c-.67187,0-1.22168-.81445-1.22168-1.45215,0-.47363.30762-.583.72559-.583.96875,0,1.27734.59375,1.27734,1.12207A.82182.82182,0,0,1,14.28711,13.23145ZM10,4V14a1,1,0,0,1-2,0V10H3v4a1,1,0,0,1-2,0V4A1,1,0,0,1,3,4V8H8V4a1,1,0,0,1,2,0Z"/></svg>', $u = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="7" x2="13" y1="4" y2="4"/><line class="ql-stroke" x1="5" x2="11" y1="14" y2="14"/><line class="ql-stroke" x1="8" x2="10" y1="14" y2="4"/></svg>', Pu = '<svg viewbox="0 0 18 18"><rect class="ql-stroke" height="10" width="12" x="3" y="4"/><circle class="ql-fill" cx="6" cy="7" r="1"/><polyline class="ql-even ql-fill" points="5 12 5 11 7 9 8 10 11 7 13 9 13 12 5 12"/></svg>', Uu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="3" x2="15" y1="14" y2="14"/><line class="ql-stroke" x1="3" x2="15" y1="4" y2="4"/><line class="ql-stroke" x1="9" x2="15" y1="9" y2="9"/><polyline class="ql-fill ql-stroke" points="3 7 3 11 5 9 3 7"/></svg>', ju = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="3" x2="15" y1="14" y2="14"/><line class="ql-stroke" x1="3" x2="15" y1="4" y2="4"/><line class="ql-stroke" x1="9" x2="15" y1="9" y2="9"/><polyline class="ql-stroke" points="5 7 5 11 3 9 5 7"/></svg>', Fu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="7" x2="11" y1="7" y2="11"/><path class="ql-even ql-stroke" d="M8.9,4.577a3.476,3.476,0,0,1,.36,4.679A3.476,3.476,0,0,1,4.577,8.9C3.185,7.5,2.035,6.4,4.217,4.217S7.5,3.185,8.9,4.577Z"/><path class="ql-even ql-stroke" d="M13.423,9.1a3.476,3.476,0,0,0-4.679-.36,3.476,3.476,0,0,0,.36,4.679c1.392,1.392,2.5,2.542,4.679.36S14.815,10.5,13.423,9.1Z"/></svg>', Hu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="6" x2="15" y1="4" y2="4"/><line class="ql-stroke" x1="6" x2="15" y1="9" y2="9"/><line class="ql-stroke" x1="6" x2="15" y1="14" y2="14"/><line class="ql-stroke" x1="3" x2="3" y1="4" y2="4"/><line class="ql-stroke" x1="3" x2="3" y1="9" y2="9"/><line class="ql-stroke" x1="3" x2="3" y1="14" y2="14"/></svg>', zu = '<svg class="" viewbox="0 0 18 18"><line class="ql-stroke" x1="9" x2="15" y1="4" y2="4"/><polyline class="ql-stroke" points="3 4 4 5 6 3"/><line class="ql-stroke" x1="9" x2="15" y1="14" y2="14"/><polyline class="ql-stroke" points="3 14 4 15 6 13"/><line class="ql-stroke" x1="9" x2="15" y1="9" y2="9"/><polyline class="ql-stroke" points="3 9 4 10 6 8"/></svg>', Vu = '<svg viewbox="0 0 18 18"><line class="ql-stroke" x1="7" x2="15" y1="4" y2="4"/><line class="ql-stroke" x1="7" x2="15" y1="9" y2="9"/><line class="ql-stroke" x1="7" x2="15" y1="14" y2="14"/><line class="ql-stroke ql-thin" x1="2.5" x2="4.5" y1="5.5" y2="5.5"/><path class="ql-fill" d="M3.5,6A0.5,0.5,0,0,1,3,5.5V3.085l-0.276.138A0.5,0.5,0,0,1,2.053,3c-0.124-.247-0.023-0.324.224-0.447l1-.5A0.5,0.5,0,0,1,4,2.5v3A0.5,0.5,0,0,1,3.5,6Z"/><path class="ql-stroke ql-thin" d="M4.5,10.5h-2c0-.234,1.85-1.076,1.85-2.234A0.959,0.959,0,0,0,2.5,8.156"/><path class="ql-stroke ql-thin" d="M2.5,14.846a0.959,0.959,0,0,0,1.85-.109A0.7,0.7,0,0,0,3.75,14a0.688,0.688,0,0,0,.6-0.736,0.959,0.959,0,0,0-1.85-.109"/></svg>', Ku = '<svg viewbox="0 0 18 18"><path class="ql-fill" d="M15.5,15H13.861a3.858,3.858,0,0,0,1.914-2.975,1.8,1.8,0,0,0-1.6-1.751A1.921,1.921,0,0,0,12.021,11.7a0.50013,0.50013,0,1,0,.957.291h0a0.914,0.914,0,0,1,1.053-.725,0.81,0.81,0,0,1,.744.762c0,1.076-1.16971,1.86982-1.93971,2.43082A1.45639,1.45639,0,0,0,12,15.5a0.5,0.5,0,0,0,.5.5h3A0.5,0.5,0,0,0,15.5,15Z"/><path class="ql-fill" d="M9.65,5.241a1,1,0,0,0-1.409.108L6,7.964,3.759,5.349A1,1,0,0,0,2.192,6.59178Q2.21541,6.6213,2.241,6.649L4.684,9.5,2.241,12.35A1,1,0,0,0,3.71,13.70722q0.02557-.02768.049-0.05722L6,11.036,8.241,13.65a1,1,0,1,0,1.567-1.24277Q9.78459,12.3777,9.759,12.35L7.316,9.5,9.759,6.651A1,1,0,0,0,9.65,5.241Z"/></svg>', Gu = '<svg viewbox="0 0 18 18"><path class="ql-fill" d="M15.5,7H13.861a4.015,4.015,0,0,0,1.914-2.975,1.8,1.8,0,0,0-1.6-1.751A1.922,1.922,0,0,0,12.021,3.7a0.5,0.5,0,1,0,.957.291,0.917,0.917,0,0,1,1.053-.725,0.81,0.81,0,0,1,.744.762c0,1.077-1.164,1.925-1.934,2.486A1.423,1.423,0,0,0,12,7.5a0.5,0.5,0,0,0,.5.5h3A0.5,0.5,0,0,0,15.5,7Z"/><path class="ql-fill" d="M9.651,5.241a1,1,0,0,0-1.41.108L6,7.964,3.759,5.349a1,1,0,1,0-1.519,1.3L4.683,9.5,2.241,12.35a1,1,0,1,0,1.519,1.3L6,11.036,8.241,13.65a1,1,0,0,0,1.519-1.3L7.317,9.5,9.759,6.651A1,1,0,0,0,9.651,5.241Z"/></svg>', Zu = '<svg viewbox="0 0 18 18"><line class="ql-stroke ql-thin" x1="15.5" x2="2.5" y1="8.5" y2="9.5"/><path class="ql-fill" d="M9.007,8C6.542,7.791,6,7.519,6,6.5,6,5.792,7.283,5,9,5c1.571,0,2.765.679,2.969,1.309a1,1,0,0,0,1.9-.617C13.356,4.106,11.354,3,9,3,6.2,3,4,4.538,4,6.5a3.2,3.2,0,0,0,.5,1.843Z"/><path class="ql-fill" d="M8.984,10C11.457,10.208,12,10.479,12,11.5c0,0.708-1.283,1.5-3,1.5-1.571,0-2.765-.679-2.969-1.309a1,1,0,1,0-1.9.617C4.644,13.894,6.646,15,9,15c2.8,0,5-1.538,5-3.5a3.2,3.2,0,0,0-.5-1.843Z"/></svg>', Wu = '<svg viewbox="0 0 18 18"><rect class="ql-stroke" height="12" width="12" x="3" y="3"/><rect class="ql-fill" height="2" width="3" x="5" y="5"/><rect class="ql-fill" height="2" width="4" x="9" y="5"/><g class="ql-fill ql-transparent"><rect height="2" width="3" x="5" y="8"/><rect height="2" width="4" x="9" y="8"/><rect height="2" width="3" x="5" y="11"/><rect height="2" width="4" x="9" y="11"/></g></svg>', Xu = '<svg viewbox="0 0 18 18"><path class="ql-stroke" d="M5,3V9a4.012,4.012,0,0,0,4,4H9a4.012,4.012,0,0,0,4-4V3"/><rect class="ql-fill" height="1" rx="0.5" ry="0.5" width="12" x="3" y="15"/></svg>', Yu = '<svg viewbox="0 0 18 18"><rect class="ql-stroke" height="12" width="12" x="3" y="3"/><rect class="ql-fill" height="12" width="1" x="5" y="3"/><rect class="ql-fill" height="12" width="1" x="12" y="3"/><rect class="ql-fill" height="2" width="8" x="5" y="8"/><rect class="ql-fill" height="1" width="3" x="3" y="5"/><rect class="ql-fill" height="1" width="3" x="3" y="7"/><rect class="ql-fill" height="1" width="3" x="3" y="10"/><rect class="ql-fill" height="1" width="3" x="3" y="12"/><rect class="ql-fill" height="1" width="3" x="12" y="5"/><rect class="ql-fill" height="1" width="3" x="12" y="7"/><rect class="ql-fill" height="1" width="3" x="12" y="10"/><rect class="ql-fill" height="1" width="3" x="12" y="12"/></svg>', Wt = {
  align: {
    "": Nu,
    center: Eu,
    right: xu,
    justify: Au
  },
  background: wu,
  blockquote: Tu,
  bold: qu,
  clean: Lu,
  code: gr,
  "code-block": gr,
  color: Su,
  direction: {
    "": Cu,
    rtl: Ou
  },
  formula: ku,
  header: {
    1: Iu,
    2: Ru,
    3: Bu,
    4: _u,
    5: Mu,
    6: Du
  },
  italic: $u,
  image: Pu,
  indent: {
    "+1": Uu,
    "-1": ju
  },
  link: Fu,
  list: {
    bullet: Hu,
    check: zu,
    ordered: Vu
  },
  script: {
    sub: Ku,
    super: Gu
  },
  strike: Zu,
  table: Wu,
  underline: Xu,
  video: Yu
}, Ju = '<svg viewbox="0 0 18 18"><polygon class="ql-stroke" points="7 11 9 13 11 11 7 11"/><polygon class="ql-stroke" points="7 7 9 5 11 7 7 7"/></svg>';
let pr = 0;
function mr(r, t) {
  r.setAttribute(t, `${r.getAttribute(t) !== "true"}`);
}
class Ee {
  constructor(t) {
    this.select = t, this.container = document.createElement("span"), this.buildPicker(), this.select.style.display = "none", this.select.parentNode.insertBefore(this.container, this.select), this.label.addEventListener("mousedown", () => {
      this.togglePicker();
    }), this.label.addEventListener("keydown", (e) => {
      switch (e.key) {
        case "Enter":
          this.togglePicker();
          break;
        case "Escape":
          this.escape(), e.preventDefault();
          break;
      }
    }), this.select.addEventListener("change", this.update.bind(this));
  }
  togglePicker() {
    this.container.classList.toggle("ql-expanded"), mr(this.label, "aria-expanded"), mr(this.options, "aria-hidden");
  }
  buildItem(t) {
    const e = document.createElement("span");
    e.tabIndex = "0", e.setAttribute("role", "button"), e.classList.add("ql-picker-item");
    const s = t.getAttribute("value");
    return s && e.setAttribute("data-value", s), t.textContent && e.setAttribute("data-label", t.textContent), e.addEventListener("click", () => {
      this.selectItem(e, !0);
    }), e.addEventListener("keydown", (n) => {
      switch (n.key) {
        case "Enter":
          this.selectItem(e, !0), n.preventDefault();
          break;
        case "Escape":
          this.escape(), n.preventDefault();
          break;
      }
    }), e;
  }
  buildLabel() {
    const t = document.createElement("span");
    return t.classList.add("ql-picker-label"), t.innerHTML = Ju, t.tabIndex = "0", t.setAttribute("role", "button"), t.setAttribute("aria-expanded", "false"), this.container.appendChild(t), t;
  }
  buildOptions() {
    const t = document.createElement("span");
    t.classList.add("ql-picker-options"), t.setAttribute("aria-hidden", "true"), t.tabIndex = "-1", t.id = `ql-picker-options-${pr}`, pr += 1, this.label.setAttribute("aria-controls", t.id), this.options = t, Array.from(this.select.options).forEach((e) => {
      const s = this.buildItem(e);
      t.appendChild(s), e.selected === !0 && this.selectItem(s);
    }), this.container.appendChild(t);
  }
  buildPicker() {
    Array.from(this.select.attributes).forEach((t) => {
      this.container.setAttribute(t.name, t.value);
    }), this.container.classList.add("ql-picker"), this.label = this.buildLabel(), this.buildOptions();
  }
  escape() {
    this.close(), setTimeout(() => this.label.focus(), 1);
  }
  close() {
    this.container.classList.remove("ql-expanded"), this.label.setAttribute("aria-expanded", "false"), this.options.setAttribute("aria-hidden", "true");
  }
  selectItem(t) {
    let e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : !1;
    const s = this.container.querySelector(".ql-selected");
    t !== s && (s != null && s.classList.remove("ql-selected"), t != null && (t.classList.add("ql-selected"), this.select.selectedIndex = Array.from(t.parentNode.children).indexOf(t), t.hasAttribute("data-value") ? this.label.setAttribute("data-value", t.getAttribute("data-value")) : this.label.removeAttribute("data-value"), t.hasAttribute("data-label") ? this.label.setAttribute("data-label", t.getAttribute("data-label")) : this.label.removeAttribute("data-label"), e && (this.select.dispatchEvent(new Event("change")), this.close())));
  }
  update() {
    let t;
    if (this.select.selectedIndex > -1) {
      const s = (
        // @ts-expect-error Fix me later
        this.container.querySelector(".ql-picker-options").children[this.select.selectedIndex]
      );
      t = this.select.options[this.select.selectedIndex], this.selectItem(s);
    } else
      this.selectItem(null);
    const e = t != null && t !== this.select.querySelector("option[selected]");
    this.label.classList.toggle("ql-active", e);
  }
}
class gn extends Ee {
  constructor(t, e) {
    super(t), this.label.innerHTML = e, this.container.classList.add("ql-color-picker"), Array.from(this.container.querySelectorAll(".ql-picker-item")).slice(0, 7).forEach((s) => {
      s.classList.add("ql-primary");
    });
  }
  buildItem(t) {
    const e = super.buildItem(t);
    return e.style.backgroundColor = t.getAttribute("value") || "", e;
  }
  selectItem(t, e) {
    super.selectItem(t, e);
    const s = this.label.querySelector(".ql-color-label"), n = t && t.getAttribute("data-value") || "";
    s && (s.tagName === "line" ? s.style.stroke = n : s.style.fill = n);
  }
}
class pn extends Ee {
  constructor(t, e) {
    super(t), this.container.classList.add("ql-icon-picker"), Array.from(this.container.querySelectorAll(".ql-picker-item")).forEach((s) => {
      s.innerHTML = e[s.getAttribute("data-value") || ""];
    }), this.defaultItem = this.container.querySelector(".ql-selected"), this.selectItem(this.defaultItem);
  }
  selectItem(t, e) {
    super.selectItem(t, e);
    const s = t || this.defaultItem;
    if (s != null) {
      if (this.label.innerHTML === s.innerHTML)
        return;
      this.label.innerHTML = s.innerHTML;
    }
  }
}
const Qu = (r) => {
  const {
    overflowY: t
  } = getComputedStyle(r, null);
  return t !== "visible" && t !== "clip";
};
class mn {
  constructor(t, e) {
    this.quill = t, this.boundsContainer = e || document.body, this.root = t.addContainer("ql-tooltip"), this.root.innerHTML = this.constructor.TEMPLATE, Qu(this.quill.root) && this.quill.root.addEventListener("scroll", () => {
      this.root.style.marginTop = `${-1 * this.quill.root.scrollTop}px`;
    }), this.hide();
  }
  hide() {
    this.root.classList.add("ql-hidden");
  }
  position(t) {
    const e = t.left + t.width / 2 - this.root.offsetWidth / 2, s = t.bottom + this.quill.root.scrollTop;
    this.root.style.left = `${e}px`, this.root.style.top = `${s}px`, this.root.classList.remove("ql-flip");
    const n = this.boundsContainer.getBoundingClientRect(), i = this.root.getBoundingClientRect();
    let l = 0;
    if (i.right > n.right && (l = n.right - i.right, this.root.style.left = `${e + l}px`), i.left < n.left && (l = n.left - i.left, this.root.style.left = `${e + l}px`), i.bottom > n.bottom) {
      const o = i.bottom - i.top, a = t.bottom - t.top + o;
      this.root.style.top = `${s - a}px`, this.root.classList.add("ql-flip");
    }
    return l;
  }
  show() {
    this.root.classList.remove("ql-editing"), this.root.classList.remove("ql-hidden");
  }
}
const th = [!1, "center", "right", "justify"], eh = ["#000000", "#e60000", "#ff9900", "#ffff00", "#008a00", "#0066cc", "#9933ff", "#ffffff", "#facccc", "#ffebcc", "#ffffcc", "#cce8cc", "#cce0f5", "#ebd6ff", "#bbbbbb", "#f06666", "#ffc266", "#ffff66", "#66b966", "#66a3e0", "#c285ff", "#888888", "#a10000", "#b26b00", "#b2b200", "#006100", "#0047b2", "#6b24b2", "#444444", "#5c0000", "#663d00", "#666600", "#003700", "#002966", "#3d1466"], sh = [!1, "serif", "monospace"], rh = ["1", "2", "3", !1], nh = ["small", !1, "large", "huge"];
class te extends Rt {
  constructor(t, e) {
    super(t, e);
    const s = (n) => {
      if (!document.body.contains(t.root)) {
        document.body.removeEventListener("click", s);
        return;
      }
      this.tooltip != null && // @ts-expect-error
      !this.tooltip.root.contains(n.target) && // @ts-expect-error
      document.activeElement !== this.tooltip.textbox && !this.quill.hasFocus() && this.tooltip.hide(), this.pickers != null && this.pickers.forEach((i) => {
        i.container.contains(n.target) || i.close();
      });
    };
    t.emitter.listenDOM("click", document.body, s);
  }
  addModule(t) {
    const e = super.addModule(t);
    return t === "toolbar" && this.extendToolbar(e), e;
  }
  buildButtons(t, e) {
    Array.from(t).forEach((s) => {
      (s.getAttribute("class") || "").split(/\s+/).forEach((i) => {
        if (i.startsWith("ql-") && (i = i.slice(3), e[i] != null))
          if (i === "direction")
            s.innerHTML = e[i][""] + e[i].rtl;
          else if (typeof e[i] == "string")
            s.innerHTML = e[i];
          else {
            const l = s.value || "";
            l != null && e[i][l] && (s.innerHTML = e[i][l]);
          }
      });
    });
  }
  buildPickers(t, e) {
    this.pickers = Array.from(t).map((n) => {
      if (n.classList.contains("ql-align") && (n.querySelector("option") == null && Dt(n, th), typeof e.align == "object"))
        return new pn(n, e.align);
      if (n.classList.contains("ql-background") || n.classList.contains("ql-color")) {
        const i = n.classList.contains("ql-background") ? "background" : "color";
        return n.querySelector("option") == null && Dt(n, eh, i === "background" ? "#ffffff" : "#000000"), new gn(n, e[i]);
      }
      return n.querySelector("option") == null && (n.classList.contains("ql-font") ? Dt(n, sh) : n.classList.contains("ql-header") ? Dt(n, rh) : n.classList.contains("ql-size") && Dt(n, nh)), new Ee(n);
    });
    const s = () => {
      this.pickers.forEach((n) => {
        n.update();
      });
    };
    this.quill.on(b.events.EDITOR_CHANGE, s);
  }
}
te.DEFAULTS = ot({}, Rt.DEFAULTS, {
  modules: {
    toolbar: {
      handlers: {
        formula() {
          this.quill.theme.tooltip.edit("formula");
        },
        image() {
          let r = this.container.querySelector("input.ql-image[type=file]");
          r == null && (r = document.createElement("input"), r.setAttribute("type", "file"), r.setAttribute("accept", this.quill.uploader.options.mimetypes.join(", ")), r.classList.add("ql-image"), r.addEventListener("change", () => {
            const t = this.quill.getSelection(!0);
            this.quill.uploader.upload(t, r.files), r.value = "";
          }), this.container.appendChild(r)), r.click();
        },
        video() {
          this.quill.theme.tooltip.edit("video");
        }
      }
    }
  }
});
class bn extends mn {
  constructor(t, e) {
    super(t, e), this.textbox = this.root.querySelector('input[type="text"]'), this.listen();
  }
  listen() {
    this.textbox.addEventListener("keydown", (t) => {
      t.key === "Enter" ? (this.save(), t.preventDefault()) : t.key === "Escape" && (this.cancel(), t.preventDefault());
    });
  }
  cancel() {
    this.hide(), this.restoreFocus();
  }
  edit() {
    let t = arguments.length > 0 && arguments[0] !== void 0 ? arguments[0] : "link", e = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : null;
    if (this.root.classList.remove("ql-hidden"), this.root.classList.add("ql-editing"), this.textbox == null)
      return;
    e != null ? this.textbox.value = e : t !== this.root.getAttribute("data-mode") && (this.textbox.value = "");
    const s = this.quill.getBounds(this.quill.selection.savedRange);
    s != null && this.position(s), this.textbox.select(), this.textbox.setAttribute("placeholder", this.textbox.getAttribute(`data-${t}`) || ""), this.root.setAttribute("data-mode", t);
  }
  restoreFocus() {
    this.quill.focus({
      preventScroll: !0
    });
  }
  save() {
    let {
      value: t
    } = this.textbox;
    switch (this.root.getAttribute("data-mode")) {
      case "link": {
        const {
          scrollTop: e
        } = this.quill.root;
        this.linkRange ? (this.quill.formatText(this.linkRange, "link", t, b.sources.USER), delete this.linkRange) : (this.restoreFocus(), this.quill.format("link", t, b.sources.USER)), this.quill.root.scrollTop = e;
        break;
      }
      case "video":
        t = ih(t);
      case "formula": {
        if (!t)
          break;
        const e = this.quill.getSelection(!0);
        if (e != null) {
          const s = e.index + e.length;
          this.quill.insertEmbed(
            s,
            // @ts-expect-error Fix me later
            this.root.getAttribute("data-mode"),
            t,
            b.sources.USER
          ), this.root.getAttribute("data-mode") === "formula" && this.quill.insertText(s + 1, " ", b.sources.USER), this.quill.setSelection(s + 2, b.sources.USER);
        }
        break;
      }
    }
    this.textbox.value = "", this.hide();
  }
}
function ih(r) {
  let t = r.match(/^(?:(https?):\/\/)?(?:(?:www|m)\.)?youtube\.com\/watch.*v=([a-zA-Z0-9_-]+)/) || r.match(/^(?:(https?):\/\/)?(?:(?:www|m)\.)?youtu\.be\/([a-zA-Z0-9_-]+)/);
  return t ? `${t[1] || "https"}://www.youtube.com/embed/${t[2]}?showinfo=0` : (t = r.match(/^(?:(https?):\/\/)?(?:www\.)?vimeo\.com\/(\d+)/)) ? `${t[1] || "https"}://player.vimeo.com/video/${t[2]}/` : r;
}
function Dt(r, t) {
  let e = arguments.length > 2 && arguments[2] !== void 0 ? arguments[2] : !1;
  t.forEach((s) => {
    const n = document.createElement("option");
    s === e ? n.setAttribute("selected", "selected") : n.setAttribute("value", String(s)), r.appendChild(n);
  });
}
const lh = [["bold", "italic", "link"], [{
  header: 1
}, {
  header: 2
}, "blockquote"]];
class yn extends bn {
  constructor(t, e) {
    super(t, e), this.quill.on(b.events.EDITOR_CHANGE, (s, n, i, l) => {
      if (s === b.events.SELECTION_CHANGE)
        if (n != null && n.length > 0 && l === b.sources.USER) {
          this.show(), this.root.style.left = "0px", this.root.style.width = "", this.root.style.width = `${this.root.offsetWidth}px`;
          const o = this.quill.getLines(n.index, n.length);
          if (o.length === 1) {
            const a = this.quill.getBounds(n);
            a != null && this.position(a);
          } else {
            const a = o[o.length - 1], c = this.quill.getIndex(a), u = Math.min(a.length() - 1, n.index + n.length - c), h = this.quill.getBounds(new dt(c, u));
            h != null && this.position(h);
          }
        } else
          document.activeElement !== this.textbox && this.quill.hasFocus() && this.hide();
    });
  }
  listen() {
    super.listen(), this.root.querySelector(".ql-close").addEventListener("click", () => {
      this.root.classList.remove("ql-editing");
    }), this.quill.on(b.events.SCROLL_OPTIMIZE, () => {
      setTimeout(() => {
        if (this.root.classList.contains("ql-hidden"))
          return;
        const t = this.quill.getSelection();
        if (t != null) {
          const e = this.quill.getBounds(t);
          e != null && this.position(e);
        }
      }, 1);
    });
  }
  cancel() {
    this.show();
  }
  position(t) {
    const e = super.position(t), s = this.root.querySelector(".ql-tooltip-arrow");
    return s.style.marginLeft = "", e !== 0 && (s.style.marginLeft = `${-1 * e - s.offsetWidth / 2}px`), e;
  }
}
p(yn, "TEMPLATE", ['<span class="ql-tooltip-arrow"></span>', '<div class="ql-tooltip-editor">', '<input type="text" data-formula="e=mc^2" data-link="https://quilljs.com" data-video="Embed URL">', '<a class="ql-close"></a>', "</div>"].join(""));
class vn extends te {
  constructor(t, e) {
    e.modules.toolbar != null && e.modules.toolbar.container == null && (e.modules.toolbar.container = lh), super(t, e), this.quill.container.classList.add("ql-bubble");
  }
  extendToolbar(t) {
    this.tooltip = new yn(this.quill, this.options.bounds), t.container != null && (this.tooltip.root.appendChild(t.container), this.buildButtons(t.container.querySelectorAll("button"), Wt), this.buildPickers(t.container.querySelectorAll("select"), Wt));
  }
}
vn.DEFAULTS = ot({}, te.DEFAULTS, {
  modules: {
    toolbar: {
      handlers: {
        link(r) {
          r ? this.quill.theme.tooltip.edit() : this.quill.format("link", !1, f.sources.USER);
        }
      }
    }
  }
});
const oh = [[{
  header: ["1", "2", "3", !1]
}], ["bold", "italic", "underline", "link"], [{
  list: "ordered"
}, {
  list: "bullet"
}], ["clean"]];
class Nn extends bn {
  constructor() {
    super(...arguments);
    p(this, "preview", this.root.querySelector("a.ql-preview"));
  }
  listen() {
    super.listen(), this.root.querySelector("a.ql-action").addEventListener("click", (e) => {
      this.root.classList.contains("ql-editing") ? this.save() : this.edit("link", this.preview.textContent), e.preventDefault();
    }), this.root.querySelector("a.ql-remove").addEventListener("click", (e) => {
      if (this.linkRange != null) {
        const s = this.linkRange;
        this.restoreFocus(), this.quill.formatText(s, "link", !1, b.sources.USER), delete this.linkRange;
      }
      e.preventDefault(), this.hide();
    }), this.quill.on(b.events.SELECTION_CHANGE, (e, s, n) => {
      if (e != null) {
        if (e.length === 0 && n === b.sources.USER) {
          const [i, l] = this.quill.scroll.descendant(lt, e.index);
          if (i != null) {
            this.linkRange = new dt(e.index - l, i.length());
            const o = lt.formats(i.domNode);
            this.preview.textContent = o, this.preview.setAttribute("href", o), this.show();
            const a = this.quill.getBounds(this.linkRange);
            a != null && this.position(a);
            return;
          }
        } else
          delete this.linkRange;
        this.hide();
      }
    });
  }
  show() {
    super.show(), this.root.removeAttribute("data-mode");
  }
}
p(Nn, "TEMPLATE", ['<a class="ql-preview" rel="noopener noreferrer" target="_blank" href="about:blank"></a>', '<input type="text" data-formula="e=mc^2" data-link="https://quilljs.com" data-video="Embed URL">', '<a class="ql-action"></a>', '<a class="ql-remove"></a>'].join(""));
class En extends te {
  constructor(t, e) {
    e.modules.toolbar != null && e.modules.toolbar.container == null && (e.modules.toolbar.container = oh), super(t, e), this.quill.container.classList.add("ql-snow");
  }
  extendToolbar(t) {
    t.container != null && (t.container.classList.add("ql-snow"), this.buildButtons(t.container.querySelectorAll("button"), Wt), this.buildPickers(t.container.querySelectorAll("select"), Wt), this.tooltip = new Nn(this.quill, this.options.bounds), t.container.querySelector(".ql-link") && this.quill.keyboard.addBinding({
      key: "k",
      shortKey: !0
    }, (e, s) => {
      t.handlers.link.call(t, !s.format.link);
    }));
  }
}
En.DEFAULTS = ot({}, te.DEFAULTS, {
  modules: {
    toolbar: {
      handlers: {
        link(r) {
          if (r) {
            const t = this.quill.getSelection();
            if (t == null || t.length === 0)
              return;
            let e = this.quill.getText(t);
            /^\S+@\S+\.\S+$/.test(e) && e.indexOf("mailto:") !== 0 && (e = `mailto:${e}`);
            const {
              tooltip: s
            } = this.quill.theme;
            s.edit("link", e);
          } else
            this.quill.format("link", !1, f.sources.USER);
        }
      }
    }
  }
});
f.register({
  "attributors/attribute/direction": Qr,
  "attributors/class/align": Xr,
  "attributors/class/background": Tc,
  "attributors/class/color": wc,
  "attributors/class/direction": tn,
  "attributors/class/font": rn,
  "attributors/class/size": ln,
  "attributors/style/align": Yr,
  "attributors/style/background": ps,
  "attributors/style/color": gs,
  "attributors/style/direction": en,
  "attributors/style/font": nn,
  "attributors/style/size": on
}, !0);
f.register({
  "formats/align": Xr,
  "formats/direction": tn,
  "formats/indent": pu,
  "formats/background": ps,
  "formats/color": gs,
  "formats/font": rn,
  "formats/size": ln,
  "formats/blockquote": Xe,
  "formats/code-block": C,
  "formats/header": Ye,
  "formats/list": Qt,
  "formats/bold": Zt,
  "formats/code": ms,
  "formats/italic": Je,
  "formats/link": lt,
  "formats/script": Qe,
  "formats/strike": ts,
  "formats/underline": es,
  "formats/formula": ae,
  "formats/image": ss,
  "formats/video": ce,
  "modules/syntax": dn,
  "modules/table": bu,
  "modules/toolbar": Es,
  "themes/bubble": vn,
  "themes/snow": En,
  "ui/icons": Wt,
  "ui/picker": Ee,
  "ui/icon-picker": pn,
  "ui/color-picker": gn,
  "ui/tooltip": mn
}, !0);
export {
  z as Module,
  lc as Parchment,
  dt as Range,
  f as default
};
