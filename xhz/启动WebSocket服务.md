# WebSocket 服务启动指南

本文档介绍如何启动项目中的 WebSocket 服务。

## 📋 服务信息

- **服务类型**：GatewayWorker WebSocket 服务
- **监听端口**：`2828`
- **注册服务端口**：`1236`
- **配置文件**：`config/worker_ws.php`
- **业务处理器**：`app\worker\events\WsBusiness`

## 🚀 启动方式

### Windows 系统

#### 方法一：使用批处理脚本（推荐）

1. 双击运行以下脚本文件：
   ```
   modules/workerman/commands/ws_worker_start_for_win.bat
   ```

2. 或者使用命令行：
   ```cmd
   cd modules/workerman/commands
   ws_worker_start_for_win.bat
   ```

#### 方法二：使用 PHP 直接启动

在项目根目录执行：
```cmd
php ./modules/workerman/commands/worker_start_for_win/start.php ws/startBusiness,ws/startGateway,ws/startRegister
```

### Linux 系统

#### 启动服务

```bash
php think worker ws start
```

#### 其他操作命令

- **停止服务**：
  ```bash
  php think worker ws stop
  ```

- **重启服务**：
  ```bash
  php think worker ws restart
  ```

- **平滑重启**（仅重启 Worker 进程，不中断连接）：
  ```bash
  php think worker ws reload
  ```

- **查看服务状态**：
  ```bash
  php think worker ws status
  ```

#### 后台运行（守护进程模式）

```bash
php think worker ws start -d
```

## 📝 服务架构说明

本项目使用 **GatewayWorker** 架构，包含三个核心组件：

1. **Register（注册服务）**
   - 端口：`127.0.0.1:1236`
   - 作用：用于 Gateway 和 BusinessWorker 之间的服务发现和通信

2. **Gateway（网关服务）**
   - 端口：`0.0.0.0:2828`
   - 作用：处理客户端连接，转发消息到 BusinessWorker

3. **BusinessWorker（业务处理服务）**
   - 进程数：2
   - 作用：处理业务逻辑，事件处理器为 `app\worker\events\WsBusiness`

## ⚙️ 配置说明

配置文件位置：`config/worker_ws.php`

主要配置项：
- **监听地址**：`0.0.0.0`（所有网络接口）
- **监听端口**：`2828`
- **进程数**：Gateway 2 个进程，BusinessWorker 2 个进程
- **心跳间隔**：55 秒
- **日志文件**：`runtime/worker/log/YYYY-MM-DD.log`
- **PID 文件**：`runtime/worker/ws.pid`

## 🌐 生产环境部署（前后端分离）

### 架构说明

在生产环境中，通常采用前后端分离架构：

- **前端服务器**：`xhz.fanchai888.xyz`（Nginx，提供静态文件和 WebSocket 反向代理）
- **后端服务器**：`xhz2.fanchai888.xyz:2828`（运行 WebSocket 服务）

### Nginx 反向代理配置

在前端服务器的 Nginx 配置中添加以下配置：

```nginx
# WebSocket 反向代理配置
location /wss {
    proxy_pass http://xhz2.fanchai888.xyz:2828;  # 代理到后端 WebSocket 服务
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
    proxy_read_timeout 3600s;      # 读取超时，WebSocket 长连接需要较长时间
    proxy_send_timeout 3600s;      # 发送超时
    proxy_connect_timeout 60s;      # 连接超时
    
    # 关闭缓冲（WebSocket 必需）
    proxy_buffering off;
    
    # 禁用代理重定向
    proxy_redirect off;
}

# 静态资源反向代理配置（storage 目录）
location /storage {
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
    proxy_cache_valid 200 30d;
    expires 30d;
}

# API 接口反向代理配置（重要！）
location /api {
    proxy_pass https://xhz2.fanchai888.xyz;
    proxy_http_version 1.1;
    
    # 传递客户端真实信息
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
```

### 前端配置

前端 WebSocket 连接地址配置（`h5/api/config.js`）：

```javascript
export const WS_URL = {
    // 开发环境WebSocket地址
    [ENV.DEV]: 'ws://127.0.0.1:2828',
    // 生产环境WebSocket地址（使用前端域名，通过Nginx反向代理到后端）
    [ENV.PROD]: 'wss://xhz.fanchai888.xyz/wss'
};
```

### 部署步骤

1. **启动后端 WebSocket 服务**

   在后端服务器（`xhz2.fanchai888.xyz`）上启动 WebSocket 服务：

   ```bash
   # 进入项目目录
   cd /www/wwwroot/xhz2.fanchai888.xyz
   
   # 启动 WebSocket 服务（守护进程模式）
   php think worker ws start -d
   
   # 验证服务是否启动
   ps aux | grep php
   netstat -tlnp | grep :2828
   ```

2. **配置前端 Nginx**

   在前端服务器的 Nginx 配置文件中添加上述 WebSocket 反向代理配置，然后重载 Nginx：

   ```bash
   # 测试配置是否正确
   nginx -t
   
   # 重载 Nginx 配置
   nginx -s reload
   # 或者
   systemctl reload nginx
   ```

3. **验证连接**

   使用浏览器控制台测试 WebSocket 连接：

   ```javascript
   const ws = new WebSocket('wss://xhz.fanchai888.xyz/wss');
   ws.onopen = () => {
       console.log('WebSocket 连接成功');
       ws.send(JSON.stringify({pathInfo: 'worker/Game/index'}));
   };
   ws.onmessage = (event) => {
       console.log('收到消息:', event.data);
   };
   ws.onerror = (error) => {
       console.error('连接错误:', error);
   };
   ```

### 注意事项

1. **防火墙配置**

   确保后端服务器的 2828 端口对前端服务器开放：

   ```bash
   # 如果使用 firewalld
   firewall-cmd --permanent --add-port=2828/tcp
   firewall-cmd --reload
   
   # 如果使用 ufw
   ufw allow 2828/tcp
   ```

2. **SSL 证书**

   如果前端使用 HTTPS（WSS），确保：
   - SSL 证书配置正确
   - Nginx 支持 WebSocket 升级（`Upgrade` 和 `Connection` 头）

3. **超时设置**

   WebSocket 是长连接，确保 Nginx 的超时设置足够长（建议 3600 秒以上）

4. **日志监控**

   定期检查 WebSocket 服务日志：

   ```bash
   tail -f runtime/worker/log/$(date +%Y-%m-%d).log
   ```

5. **进程管理**

   建议使用进程管理工具（如 Supervisor 或 systemd）管理 WebSocket 服务，确保服务异常退出后自动重启。

## 🔍 验证服务是否启动成功

### 1. 检查进程

**Windows：**
```cmd
tasklist | findstr php
```

**Linux：**
```bash
ps aux | grep php
```

应该能看到以下进程：
- `baWebSocketRegister`
- `baWebSocketGateway`
- `baWebSocketBusiness`

### 2. 检查端口

**Windows：**
```cmd
netstat -ano | findstr :2828
netstat -ano | findstr :1236
```

**Linux：**
```bash
netstat -tlnp | grep :2828
netstat -tlnp | grep :1236
```

### 3. 查看日志

日志文件位置：`runtime/worker/log/YYYY-MM-DD.log`

查看最新日志：
```bash
tail -f runtime/worker/log/$(date +%Y-%m-%d).log
```

### 4. 使用 WebSocket 客户端测试

可以使用浏览器控制台或 WebSocket 客户端工具连接测试：

```javascript
// 浏览器控制台测试
const ws = new WebSocket('ws://127.0.0.1:2828');
ws.onopen = () => {
    console.log('连接成功');
    ws.send(JSON.stringify({pathInfo: 'worker/Game/index'}));
};
ws.onmessage = (event) => {
    console.log('收到消息:', event.data);
};
ws.onerror = (error) => {
    console.error('连接错误:', error);
};
```

## ⚠️ 常见问题

### 1. 端口被占用

如果端口 2828 或 1236 已被占用，需要：
- 修改 `config/worker_ws.php` 中的端口配置
- 或者停止占用端口的进程

### 2. Windows 系统启动失败

Windows 系统不支持 `php think worker` 命令，请使用批处理脚本启动。

### 3. Linux 系统缺少扩展

确保已安装以下 PHP 扩展：
- `pcntl`
- `posix`

安装方法：
```bash
# Ubuntu/Debian
sudo apt-get install php-pcntl php-posix

# CentOS/RHEL
sudo yum install php-pcntl php-posix
```

### 4. 权限问题

确保以下目录有写入权限：
- `runtime/worker/`（日志和 PID 文件）

```bash
chmod -R 755 runtime/worker
```

## 📚 相关文件

- 配置文件：`config/worker_ws.php`
- 业务处理器：`app/worker/events/WsBusiness.php`
- 启动脚本（Windows）：`modules/workerman/commands/ws_worker_start_for_win.bat`
- 启动脚本（Linux）：`modules/workerman/servers/ws/start*.php`

## 🔗 相关链接

- [Workerman 官方文档](https://www.workerman.net/)
- [GatewayWorker 文档](https://www.workerman.net/doc/gateway-worker/)

---

**注意**：启动 WebSocket 服务前，请确保：
1. PHP 版本 >= 8.1
2. 已安装 Workerman 和 GatewayWorker 扩展
3. 数据库连接正常
4. 相关目录权限正确

