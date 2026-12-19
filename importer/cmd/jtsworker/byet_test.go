package main

import "testing"

// 真实抓取自 ByetHost（gt.tc）免费主机的 JS 挑战页片段；期望值用 Node crypto aes-128-cbc 独立算出。
const sampleByetChallenge = `<html><body><script type="text/javascript" src="/aes.js" ></script><script>function toNumbers(d){var e=[];d.replace(/(..)/g,function(d){e.push(parseInt(d,16))});return e}function toHex(){for(var d=[],d=1==arguments.length&&arguments[0].constructor==Array?arguments[0]:arguments,e="",f=0;f<d.length;f++)e+=(16>d[f]?"0":"")+d[f].toString(16);return e.toLowerCase()}var a=toNumbers("f655ba9d09a112d4968c63579db590b4"),b=toNumbers("98344c2eee86c3994890592585b49f80"),c=toNumbers("25021b9ae8a52e6c6f086e3b21e1c9a9");document.cookie="__test="+toHex(slowAES.decrypt(c,2,a,b))+"; max-age=21600; expires=Thu, 31-Dec-37 23:55:55 GMT; path=/"; location.href="http://1145.gt.tc/JTS-Build/?i=1";</script><noscript>This site requires Javascript to work, please enable Javascript in your browser or use a browser with Javascript support</noscript></body></html>`

func TestSolveByetChallenge(t *testing.T) {
	got, ok := solveByetChallenge(sampleByetChallenge)
	if !ok {
		t.Fatal("solveByetChallenge: ok=false, want true")
	}
	const want = "8ed464f23dcf419aa3e9df996ab5354a"
	if got != want {
		t.Fatalf("cookie = %q, want %q", got, want)
	}
}

func TestSolveByetChallengeNotChallenge(t *testing.T) {
	if _, ok := solveByetChallenge(`<html><body>{"ok":true}</body></html>`); ok {
		t.Fatal("normal HTML should not be recognized as challenge")
	}
	if _, ok := solveByetChallenge(`<script>var a=toNumbers("zz"),b=toNumbers("zz"),c=toNumbers("zz")</script>`); ok {
		t.Fatal("bad hex should not be recognized as challenge")
	}
}
