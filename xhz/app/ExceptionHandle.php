<?php

namespace app;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\Handle;
use think\exception\HttpException;
use think\exception\HttpResponseException;
use think\exception\ValidateException;
use think\facade\Log;
use think\Response;
use think\Request;
use Throwable;

/**
 * 应用异常处理类
 */
class ExceptionHandle extends Handle
{
    /**
     * 不需要记录信息（日志）的异常类列表
     * @var array
     */
    protected $ignoreReport = [
        HttpException::class,
        HttpResponseException::class,
        ModelNotFoundException::class,
        DataNotFoundException::class,
        ValidateException::class,
    ];

    /**
     * 记录异常信息（包括日志或者其它方式记录）
     *
     * @access public
     * @param Throwable $exception
     * @return void
     */
    public function report(Throwable $exception): void
    {
        // 使用内置的方式记录异常日志
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @access public
     * @param Request   $request
     * @param Throwable $e
     * @return Response
     */
    public function render(Request $request, Throwable $e): Response
    {
        // 添加自定义异常处理机制
        // 记录异常信息，特别是对于 API 请求
        if ($request->isJson() || str_contains($request->pathinfo(), 'admin/auth.Admin')) {
            $errorMsg = $e->getMessage();
            $errorClass = get_class($e);
            $errorFile = $e->getFile();
            $errorLine = $e->getLine();
            
            \think\facade\Log::error('ExceptionHandle::render() - 捕获异常');
            \think\facade\Log::error('ExceptionHandle::render() - 请求路径：' . $request->pathinfo());
            \think\facade\Log::error('ExceptionHandle::render() - 错误消息：' . ($errorMsg ?: '（空）'));
            \think\facade\Log::error('ExceptionHandle::render() - 错误类型：' . $errorClass);
            \think\facade\Log::error('ExceptionHandle::render() - 错误文件：' . $errorFile);
            \think\facade\Log::error('ExceptionHandle::render() - 错误行号：' . $errorLine);
            \think\facade\Log::error('ExceptionHandle::render() - 堆栈跟踪：' . substr($e->getTraceAsString(), 0, 2000));
        }

        // 其他错误交给系统处理
        return parent::render($request, $e);
    }

    /**
     * 收集异常数据
     */
    protected function convertExceptionToArray(Throwable $exception): array
    {
        $originalMessage = $this->getMessage($exception);
        $exceptionClass = get_class($exception);
        
        // 记录异常信息，特别是对于 API 请求
        if ($this->app->request->isJson() || str_contains($this->app->request->pathinfo(), 'admin/auth.Admin')) {
            \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 处理异常');
            \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 请求路径：' . $this->app->request->pathinfo());
            \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 原始错误消息：' . ($originalMessage ?: '（空）'));
            \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 异常类型：' . $exceptionClass);
            \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 错误文件：' . $exception->getFile());
            \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 错误行号：' . $exception->getLine());
        }
        
        if ($this->app->isDebug()) {
            // 调试模式，获取详细的错误信息
            $traces        = [];
            $nextException = $exception;
            do {
                $traces[] = [
                    'name'    => $nextException::class,
                    'file'    => $nextException->getFile(),
                    'line'    => $nextException->getLine(),
                    'code'    => $this->getCode($nextException),
                    'message' => $this->getMessage($nextException),
                    'trace'   => $nextException->getTrace(),
                    'source'  => $this->getSourceCode($nextException),
                ];
            } while ($nextException = $nextException->getPrevious());

            // 循环引用检测并直接置空 traces（比起循环引用导致的报错，置空后开发者能得到更多真实的错误信息）
            if ($this->app->request->isJson()) {
                $json = json_encode($traces, JSON_UNESCAPED_UNICODE);
                if (false === $json && in_array(json_last_error(), [JSON_ERROR_DEPTH, JSON_ERROR_RECURSION])) {
                    $traces = [];
                }
            }

            $data = [
                'code'    => $this->getCode($exception),
                'message' => $originalMessage,
                'traces'  => $traces,
                'datas'   => $this->getExtendData($exception),
                'tables'  => [
                    'GET Data'            => $this->app->request->get(),
                    'POST Data'           => $this->app->request->post(),
                    'Files'               => $this->app->request->file(),
                    'Cookies'             => $this->app->request->cookie(),
                    'Session'             => $this->app->exists('session') ? $this->app->session->all() : [],
                    'Server/Request Data' => $this->app->request->server(),
                ],
            ];
        } else {
            // 部署模式仅显示 Code 和 Message
            $data = [
                'code'    => $this->getCode($exception),
                'message' => $originalMessage,
            ];

            if (!$this->app->config->get('app.show_error_msg')) {
                // 不显示详细错误信息
                $errorMessage = $this->app->config->get('app.error_message');
                \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 使用配置的错误消息：' . $errorMessage);
                $data['message'] = $errorMessage;
            } else {
                // 如果原始消息为空，使用配置的错误消息
                if (empty($originalMessage)) {
                    $errorMessage = $this->app->config->get('app.error_message');
                    \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 原始消息为空，使用配置的错误消息：' . $errorMessage);
                    $data['message'] = $errorMessage;
                } else {
                    \think\facade\Log::error('ExceptionHandle::convertExceptionToArray() - 显示原始错误消息：' . $originalMessage);
                }
            }
        }

        return $data;
    }
}
