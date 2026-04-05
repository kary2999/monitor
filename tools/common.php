<?php
// ── 公共代理：工具页面需要服务端转发跨域请求 ──
if (isset($_GET['proxy'])) {
    $allowed = [
        'debug_user'     => 'https://app.nn88zl.com/spot/read/debug/user',
        'user_load'      => 'https://app.nn88zl.com/spot/read/debug/userLoad',
        'price_list'     => 'https://app.nn88zl.com/spot/read/debug/exchangePriceList',
        'exchange_price' => 'https://app.nn88zl.com/spot/read/debug/exchangePrice',
        'ticker'         => 'https://app.nn88zl.com/spot/read/pub/ticker',
        'depth_len'      => 'http://18.177.36.184/spot/debug/depth',
        'depth_dev1'     => 'https://app.hxexchge1.com/spot/read/debug/depth',
        'depth_prod'     => 'https://app.bullxcow.com/spot/read/debug/depth',
        'translate'      => 'https://translate.googleapis.com/translate_a/single',
        'bn_depth'       => 'https://api.binance.com/api/v3/depth',
        'gt_depth'       => 'https://api.gateio.ws/api/v4/spot/order_book',
        'okx_depth'      => 'https://www.okx.com/api/v5/market/books',
        'kc_depth'       => 'https://api.kucoin.com/api/v1/market/orderbook/level2_100',
        'bg_depth'       => 'https://api.bitget.com/api/v2/spot/market/orderbook',
        'kc_token'       => null,
        'all_depth'      => null,   // 批量获取所有交易所深度
    ];
    $key = $_GET['proxy'];
    if (!array_key_exists($key, $allowed)) { http_response_code(400); echo '{"error":"bad proxy"}'; exit; }
    // KuCoin WS token：POST to bullet-public
    if ($key === 'kc_token') {
        $ch = curl_init('https://api.kucoin.com/api/v1/bullet-public');
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_USERAGENT=>'Mozilla/5.0']);
        $body = curl_exec($ch); curl_close($ch);
        header('Content-Type: application/json'); header('Access-Control-Allow-Origin: *');
        echo $body ?: '{"error":"kc_token failed"}'; exit;
    }

    // 批量获取所有交易所深度（服务端并行请求）
    if ($key === 'all_depth') {
        $symbol = $_GET['symbol'] ?? 'BTCUSDT';
        $limit  = intval($_GET['limit'] ?? 100);
        
        // 构建各交易所请求
        $urls = [
            'bn'  => "https://api.binance.com/api/v3/depth?symbol={$symbol}&limit={$limit}",
            'gt'  => "https://api.gateio.ws/api/v4/spot/order_book?currency_pair=" . preg_replace('/([A-Z]+)(USDT|BTC|ETH)$/', '$1_$2', $symbol) . "&limit={$limit}",
            'okx' => "https://www.okx.com/api/v5/market/books?instId=" . preg_replace('/([A-Z]+)(USDT|BTC|ETH)$/', '$1-$2', $symbol) . "&sz={$limit}",
            'kc'  => "https://api.kucoin.com/api/v1/market/orderbook/level2_100?symbol=" . preg_replace('/([A-Z]+)(USDT|BTC|ETH)$/', '$1-$2', $symbol),
            'bg'  => "https://api.bitget.com/api/v2/spot/market/orderbook?symbol={$symbol}&limit={$limit}",
        ];

        // 使用 curl_multi 并行请求
        $mh = curl_multi_init();
        $chs = [];
        foreach ($urls as $ex => $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'Mozilla/5.0',
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            curl_multi_add_handle($mh, $ch);
            $chs[$ex] = $ch;
        }

        // 执行并行请求
        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) curl_multi_select($mh);
        } while ($active && $status == CURLM_OK);

        // 收集结果
        $result = ['ts' => time()];
        foreach ($chs as $ex => $ch) {
            $body = curl_multi_getcontent($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $data = json_decode($body, true);
            if ($code == 200 && $data) {
                // 统一格式: {asks:[[price,qty],...], bids:[[price,qty],...]}
                switch ($ex) {
                    case 'bn':
                        $result[$ex] = ['asks' => $data['asks'] ?? [], 'bids' => $data['bids'] ?? []];
                        break;
                    case 'gt':
                        $result[$ex] = ['asks' => $data['asks'] ?? [], 'bids' => $data['bids'] ?? []];
                        break;
                    case 'okx':
                        $d = $data['data'][0] ?? [];
                        $result[$ex] = ['asks' => $d['asks'] ?? [], 'bids' => $d['bids'] ?? []];
                        break;
                    case 'kc':
                        $d = $data['data'] ?? [];
                        $result[$ex] = ['asks' => $d['asks'] ?? [], 'bids' => $d['bids'] ?? []];
                        break;
                    case 'bg':
                        $d = $data['data'] ?? [];
                        $result[$ex] = ['asks' => $d['asks'] ?? [], 'bids' => $d['bids'] ?? []];
                        break;
                }
            } else {
                $result[$ex] = ['error' => "HTTP {$code}", 'asks' => [], 'bids' => []];
            }
        }
        curl_multi_close($mh);

        header('Content-Type: application/json');
        header('Access-Control-Allow-Origin: *');
        echo json_encode($result);
        exit;
    }
    $base = $allowed[$key];
    $qs   = $_SERVER['QUERY_STRING'] ?? '';
    $qs = preg_replace('/(?:^|&)proxy=[^&]*/', '', $qs);
    $qs = ltrim($qs, '&');
    $url = $base . ($qs ? '?'.$qs : '');
    $ch  = curl_init();
    $curlOpts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Accept-Language: zh-CN,zh;q=0.9,en;q=0.8'],
    ];
    if ($key === 'translate' && isset($_GET['q'])) {
        $postBody = http_build_query(['q' => $_GET['q']]);
        $newUrl   = preg_replace('/[&?]q=[^&]*/', '', $url);
        $curlOpts[CURLOPT_URL]        = rtrim($newUrl, '&?');
        $curlOpts[CURLOPT_POST]       = true;
        $curlOpts[CURLOPT_POSTFIELDS] = $postBody;
        $curlOpts[CURLOPT_HTTPHEADER] = ['Referer: https://translate.google.com/','Accept-Language: zh-CN,zh;q=0.9'];
    }
    curl_setopt_array($ch, $curlOpts);
    $body  = curl_exec($ch);
    $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ctype = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    http_response_code($code ?: 502);
    header('Content-Type: ' . ($ctype ?: 'application/json'));
    header('Access-Control-Allow-Origin: *');
    echo $body ?: '{"error":"empty response"}';
    exit;
}
