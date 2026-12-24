/**
 * Runs the billing application with several PHP processes on one port.
 *
 *     node examples/serve.mjs            # http://localhost:8000
 *
 * "php artisan serve" answers one request at a time on Windows, which can be too
 * slow to reach a limit of 120 requests a minute. For local use only: in
 * production, a web server with PHP-FPM does this.
 *
 * PORT and PHP_PROCESSES change the port and the number of processes.
 */
import { spawn } from 'node:child_process';
import { connect, createServer } from 'node:net';
import { fileURLToPath } from 'node:url';

const port = Number(process.env.PORT ?? 8000);
const processes = Number(process.env.PHP_PROCESSES ?? 4);
const publicFolder = fileURLToPath(new URL('../public', import.meta.url));
const router = fileURLToPath(new URL('../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php', import.meta.url));

const workers = [];
let stopping = false;
let turn = 0;

function stop(code) {
    if (stopping) return;
    stopping = true;
    for (const worker of workers) worker.kill();
    process.exit(code);
}

// Every new connection goes to the next PHP process.
const server = createServer((client) => {
    const worker = connect(port + 1 + (turn++ % processes), '127.0.0.1');

    client.on('error', () => worker.destroy()).on('close', () => worker.destroy());
    worker.on('error', () => client.destroy()).on('close', () => client.destroy());
    client.pipe(worker).pipe(client);
});

server.on('error', (error) => {
    console.error(error.code === 'EADDRINUSE' ? `Port ${port} is in use. Stop "php artisan serve" first.` : error.message);
    stop(1);
});

server.listen(port, '127.0.0.1', () => {
    for (let i = 1; i <= processes; i++) {
        const worker = spawn('php', ['-S', `127.0.0.1:${port + i}`, router], { cwd: publicFolder, stdio: 'ignore' });

        worker.on('error', (error) => {
            console.error(`PHP could not be started: ${error.message}`);
            stop(1);
        });
        worker.on('exit', () => {
            if (stopping) return;
            console.error(`A PHP process stopped. Is port ${port + i} in use?`);
            stop(1);
        });
        workers.push(worker);
    }

    console.log(`Billing application with ${processes} PHP processes: http://localhost:${port} (Ctrl+C to stop)`);
});

process.on('SIGINT', () => stop(0));
process.on('SIGTERM', () => stop(0));
