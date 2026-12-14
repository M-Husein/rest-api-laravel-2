<!DOCTYPE html>
<html lang="en" data-nosnippet="true">
<head>
<meta name="robots" content="none,nosnippet,noarchive">
<title>Authenticating…</title>
<script>
try{
  const bc = new BroadcastChannel("{{ env('VITE_BC_NAME') }}");
  bc.postMessage({
    type: {{ ($mode ?? 'login') === 'link' ? "'OAUTH_LINK_SUCCESS'" : "'OAUTH_SUCCESS'" }},
    provider: '{{ $provider }}',
    mode: '{{ $mode ?? 'login' }}',
    @if(!empty($error ?? null))
    error: '{{ $error }}',
    @endif
  });
  bc.close();
}catch(e){
  console.error(e);
}finally{
  window.close();
}
</script>
</head>
<body>
</body></html>
