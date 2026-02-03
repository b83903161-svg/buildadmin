# 前端 Nginx 配置 - 正确的 location 顺序

## 关键问题

Nginx 的 `location` 匹配有优先级，**更具体的路径必须放在 `location /` 之前**，否则会被 `location /` 捕获。

## 正确的配置顺序

```nginx
server
{
    listen 80;
    listen 443 ssl;
    listen 443 quic;
    http2 on;
    server_name xhz.fanchai888.xyz;
    index index.php index.html index.htm default.php default.htm default.html;
    root /www/wwwroot/xhz.fanchai888.xyz;

    # ... SSL 配置 ...

    #禁止访问的文件或目录
    location ~ ^/(\.user.ini|\.htaccess|\.git|\.env|\.svn|\.project|LICENSE|README.md)
    {
        return 404;
    }

    # ========== 重要：这些 location 必须在 location / 之前 ==========
    
    # 1. 静态资源反向代理配置（storage 目录）- 使用 ^~ 确保优先匹配
    location ^~ /storage {
        proxy_pass https://xhz2.fanchai888.xyz;
        proxy_http_version 1.1;
        
        # 传递客户端真实信息
        proxy_set_header Host xhz2.fanchai888.xyz;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        
        # 超时设置
        proxy_connect_timeout 60s;
        proxy_send_timeout 60s;
        proxy_read_timeout 60s;
        
        # 禁用代理重定向
        proxy_redirect off;
        
        # 缓存静态资源
        expires 30d;
    }

    # 2. API 接口反向代理配置 - 使用 ^~ 确保优先匹配
    location ^~ /api {
        proxy_pass https://xhz2.fanchai888.xyz;
        proxy_http_version 1.1;
        
        # 重要：Host 应该设置为后端服务器的域名
        proxy_set_header Host xhz2.fanchai888.xyz;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        
        # 重要：传递 server 请求头，标识为服务器端请求，避免被重定向到 index.html
        proxy_set_header server "true";
        
        # 超时设置
        proxy_connect_timeout 60s;
        proxy_send_timeout 60s;
        proxy_read_timeout 60s;
        
        # 禁用代理重定向
        proxy_redirect off;
        
        # 处理 CORS（如果需要跨域）
        add_header Access-Control-Allow-Origin * always;
        add_header Access-Control-Allow-Methods 'GET, POST, PUT, DELETE, OPTIONS' always;
        add_header Access-Control-Allow-Headers 'DNT,User-Agent,X-Requested-With,If-Modified-Since,Cache-Control,Content-Type,Range,Authorization,ba-user-token' always;
        add_header Access-Control-Expose-Headers 'Content-Length,Content-Range' always;
        
        # 处理 OPTIONS 预检请求
        if ($request_method = 'OPTIONS') {
            add_header Access-Control-Allow-Origin * always;
            add_header Access-Control-Allow-Methods 'GET, POST, PUT, DELETE, OPTIONS' always;
            add_header Access-Control-Allow-Headers 'DNT,User-Agent,X-Requested-With,If-Modified-Since,Cache-Control,Content-Type,Range,Authorization,ba-user-token' always;
            add_header Access-Control-Max-Age 1728000;
            add_header Content-Type 'text/plain; charset=utf-8';
            add_header Content-Length 0;
            return 204;
        }
    }

    # 3. WebSocket 反向代理配置 - 使用 ^~ 确保优先匹配
    location ^~ /wss {
        proxy_pass http://xhz2.fanchai888.xyz:2828;
        proxy_http_version 1.1;
        
        # WebSocket 升级必需的头
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        
        # 传递客户端真实信息
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        
        # WebSocket 超时设置（重要！）
        proxy_read_timeout 3600s;
        proxy_send_timeout 3600s;
        proxy_connect_timeout 60s;
        
        # 关闭缓冲（WebSocket 必需）
        proxy_buffering off;
        
        # 禁用代理重定向
        proxy_redirect off;
    }

    # ========== 以上必须在 location / 之前 ==========

    # 4. 前端路由配置（Vue Router history 模式）- 必须放在最后
    location / {
        try_files $uri $uri/ /index.html;
    }

    #一键申请SSL证书验证目录相关设置
    location ~ \.well-known{
        allow all;
    }

    #禁止在证书验证目录放入敏感文件
    if ( $uri ~ "^/\.well-known/.*\.(php|jsp|py|js|css|lua|ts|go|zip|tar\.gz|rar|7z|sql|bak)$" ) {
        return 403;
    }

    location ~ .*\.(gif|jpg|jpeg|png|bmp|swf)$
    {
        expires      30d;
        error_log /dev/null;
        access_log /dev/null;
    }

    location ~ .*\.(js|css)?$
    {
        expires      12h;
        error_log /dev/null;
        access_log /dev/null;
    }
    
    access_log  /www/wwwlogs/xhz.fanchai888.xyz.log;
    error_log  /www/wwwlogs/xhz.fanchai888.xyz.error.log;
}
```

## 关键修改点

1. **将 `location /storage` 移到 `location /` 之前**
2. **将 `location /api` 移到 `location /` 之前**
3. **将 `location /wss` 移到 `location /` 之前**
4. **`location /` 必须放在最后，作为兜底配置**

## Nginx location 匹配优先级

1. **精确匹配** `location = /path`
2. **前缀匹配（优先）** `location ^~ /path`
3. **正则匹配** `location ~ /path`
4. **前缀匹配（普通）** `location /path`
5. **通用匹配** `location /`

由于你使用的是普通前缀匹配，所以顺序很重要：**更具体的路径必须放在 `location /` 之前**。

## 验证

配置后：
1. 测试配置：`nginx -t`
2. 重载 Nginx：`nginx -s reload`
3. 测试图片：访问 `https://xhz.fanchai888.xyz/storage/default/20251113/xxx.png` 应该能正常显示

