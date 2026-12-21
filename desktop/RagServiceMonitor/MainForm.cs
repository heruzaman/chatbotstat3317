using System.Diagnostics;
using System.Net;

namespace RagServiceMonitor;

internal sealed class MainForm : Form
{
    private const string OllamaUrl = "http://127.0.0.1:11434/api/tags";
    private const string ApiUrl = "http://127.0.0.1:8000/";

    private readonly HttpClient _httpClient = new() { Timeout = TimeSpan.FromSeconds(2) };
    private readonly System.Windows.Forms.Timer _monitorTimer = new() { Interval = 3000 };
    private readonly string? _projectRoot = FindProjectRoot();
    private readonly Label _projectLabel = new();
    private readonly Label _ollamaStatus = CreateStatusLabel();
    private readonly Label _apiStatus = CreateStatusLabel();
    private readonly Button _startOllamaButton = new() { Text = "Start" };
    private readonly Button _stopOllamaButton = new() { Text = "Stop", Enabled = false };
    private readonly Button _startApiButton = new() { Text = "Start" };
    private readonly Button _stopApiButton = new() { Text = "Stop", Enabled = false };
    private readonly TextBox _activityLog = new();

    private Process? _ollamaProcess;
    private Process? _apiProcess;
    private bool _refreshing;
    private bool _startingOllama;
    private bool _startingApi;

    public MainForm()
    {
        Text = "RAG Service Monitor";
        StartPosition = FormStartPosition.CenterScreen;
        MinimumSize = new Size(700, 460);
        ClientSize = new Size(820, 540);
        Font = new Font("Segoe UI", 9F);

        BuildLayout();

        _startOllamaButton.Click += async (_, _) => await StartOllamaAsync();
        _stopOllamaButton.Click += async (_, _) => await StopServiceAsync(isOllama: true);
        _startApiButton.Click += async (_, _) => await StartApiAsync();
        _stopApiButton.Click += async (_, _) => await StopServiceAsync(isOllama: false);
        _monitorTimer.Tick += async (_, _) => await RefreshStatusesAsync();
        Shown += async (_, _) =>
        {
            AddLog("Monitoring Ollama dan PHP RAG API.");
            _monitorTimer.Start();
            await RefreshStatusesAsync();
        };
        FormClosed += (_, _) =>
        {
            _monitorTimer.Stop();
            _monitorTimer.Dispose();
            _httpClient.Dispose();
            _ollamaProcess?.Dispose();
            _apiProcess?.Dispose();
        };
    }

    private void BuildLayout()
    {
        var layout = new TableLayoutPanel
        {
            Dock = DockStyle.Fill,
            Padding = new Padding(18),
            ColumnCount = 1,
            RowCount = 4,
        };
        layout.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
        layout.RowStyles.Add(new RowStyle(SizeType.Absolute, 72));
        layout.RowStyles.Add(new RowStyle(SizeType.Absolute, 210));
        layout.RowStyles.Add(new RowStyle(SizeType.Absolute, 34));
        layout.RowStyles.Add(new RowStyle(SizeType.Percent, 100));

        var heading = new Label
        {
            Dock = DockStyle.Fill,
            Text = "RAG Service Monitor",
            Font = new Font("Segoe UI Semibold", 18F),
            TextAlign = ContentAlignment.MiddleLeft,
        };
        layout.Controls.Add(heading, 0, 0);

        var cards = new TableLayoutPanel
        {
            Dock = DockStyle.Fill,
            ColumnCount = 2,
            RowCount = 1,
            Margin = new Padding(0, 4, 0, 8),
        };
        cards.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 50));
        cards.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 50));
        cards.Controls.Add(
            CreateServiceCard("Ollama", OllamaUrl, _ollamaStatus, _startOllamaButton, _stopOllamaButton),
            0,
            0);
        cards.Controls.Add(
            CreateServiceCard("PHP RAG API", ApiUrl, _apiStatus, _startApiButton, _stopApiButton),
            1,
            0);
        layout.Controls.Add(cards, 0, 1);

        _projectLabel.Dock = DockStyle.Fill;
        _projectLabel.TextAlign = ContentAlignment.MiddleLeft;
        _projectLabel.AutoEllipsis = true;
        _projectLabel.Text = _projectRoot is null
            ? "Folder proyek tidak ditemukan. Letakkan aplikasi di dalam folder proyek."
            : $"Proyek: {_projectRoot}";
        layout.Controls.Add(_projectLabel, 0, 2);

        _activityLog.Dock = DockStyle.Fill;
        _activityLog.Multiline = true;
        _activityLog.ReadOnly = true;
        _activityLog.ScrollBars = ScrollBars.Vertical;
        _activityLog.BackColor = SystemColors.Window;
        layout.Controls.Add(_activityLog, 0, 3);

        Controls.Add(layout);

        if (_projectRoot is null)
        {
            _startApiButton.Enabled = false;
        }
    }

    private static Control CreateServiceCard(
        string name,
        string endpoint,
        Label status,
        Button startButton,
        Button stopButton)
    {
        var card = new GroupBox
        {
            Dock = DockStyle.Fill,
            Text = name,
            Padding = new Padding(12),
            Margin = new Padding(0, 0, 10, 0),
        };
        var contents = new TableLayoutPanel
        {
            Dock = DockStyle.Fill,
            ColumnCount = 1,
            RowCount = 4,
        };
        contents.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
        contents.RowStyles.Add(new RowStyle(SizeType.Absolute, 32));
        contents.RowStyles.Add(new RowStyle(SizeType.Absolute, 40));
        contents.RowStyles.Add(new RowStyle(SizeType.Absolute, 42));
        contents.RowStyles.Add(new RowStyle(SizeType.Percent, 100));

        var endpointLabel = new Label
        {
            Dock = DockStyle.Fill,
            Text = endpoint,
            ForeColor = SystemColors.GrayText,
            TextAlign = ContentAlignment.MiddleLeft,
            AutoEllipsis = true,
        };
        status.Text = "Memeriksa...";
        status.Dock = DockStyle.Fill;
        status.TextAlign = ContentAlignment.MiddleLeft;

        var buttons = new FlowLayoutPanel
        {
            Dock = DockStyle.Fill,
            FlowDirection = FlowDirection.LeftToRight,
            WrapContents = false,
        };
        startButton.Width = 100;
        stopButton.Width = 100;
        buttons.Controls.Add(startButton);
        buttons.Controls.Add(stopButton);

        contents.Controls.Add(endpointLabel, 0, 0);
        contents.Controls.Add(status, 0, 1);
        contents.Controls.Add(buttons, 0, 2);
        card.Controls.Add(contents);
        return card;
    }

    private async Task RefreshStatusesAsync()
    {
        if (_refreshing || IsDisposed)
        {
            return;
        }

        _refreshing = true;
        try
        {
            var results = await Task.WhenAll(CheckOllamaAsync(), CheckApiAsync());
            UpdateServiceDisplay(
                results[0],
                _ollamaProcess,
                _startingOllama,
                _ollamaStatus,
                _startOllamaButton,
                _stopOllamaButton);
            UpdateServiceDisplay(
                results[1],
                _apiProcess,
                _startingApi,
                _apiStatus,
                _startApiButton,
                _stopApiButton);
        }
        finally
        {
            _refreshing = false;
        }
    }

    private async Task<bool> CheckOllamaAsync()
    {
        try
        {
            using var response = await _httpClient.GetAsync(OllamaUrl);
            return response.IsSuccessStatusCode;
        }
        catch (HttpRequestException)
        {
            return false;
        }
        catch (TaskCanceledException)
        {
            return false;
        }
    }

    private async Task<bool> CheckApiAsync()
    {
        try
        {
            using var response = await _httpClient.GetAsync(ApiUrl);
            return response.StatusCode == HttpStatusCode.MethodNotAllowed;
        }
        catch (HttpRequestException)
        {
            return false;
        }
        catch (TaskCanceledException)
        {
            return false;
        }
    }

    private static void UpdateServiceDisplay(
        bool isReachable,
        Process? process,
        bool isStarting,
        Label status,
        Button startButton,
        Button stopButton)
    {
        var isManagedProcessRunning = IsProcessRunning(process);
        if (isReachable)
        {
            status.Text = isManagedProcessRunning ? "Aktif (dijalankan aplikasi)" : "Aktif (proses eksternal)";
        }
        else if (isStarting || isManagedProcessRunning)
        {
            status.Text = "Sedang mulai...";
        }
        else
        {
            status.Text = "Tidak aktif";
        }

        startButton.Enabled = !isReachable && !isStarting && !isManagedProcessRunning;
        stopButton.Enabled = isManagedProcessRunning;
    }

    private async Task StartOllamaAsync()
    {
        _startingOllama = true;
        _startOllamaButton.Enabled = false;
        try
        {
            if (await CheckOllamaAsync())
            {
                AddLog("Ollama sudah aktif.");
                return;
            }

            var executable = FindExecutable("ollama.exe")
                ?? Path.Combine(
                    Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                    "Programs",
                    "Ollama",
                    "ollama.exe");
            if (!File.Exists(executable) && !IsOnPath(executable))
            {
                throw new FileNotFoundException("ollama.exe tidak ditemukan. Pasang Ollama atau tambahkan ke PATH.");
            }

            _ollamaProcess = StartManagedProcess(executable, Environment.CurrentDirectory, "serve");
            AddLog("Memulai Ollama...");
            await WaitForServiceAsync(CheckOllamaAsync, _ollamaProcess, "Ollama");
            AddLog("Ollama siap.");
        }
        catch (Exception exception) when (IsServiceStartException(exception))
        {
            ShowStartError("Ollama", exception);
        }
        finally
        {
            _startingOllama = false;
            await RefreshStatusesAsync();
        }
    }

    private async Task StartApiAsync()
    {
        _startingApi = true;
        _startApiButton.Enabled = false;
        try
        {
            if (_projectRoot is null)
            {
                throw new DirectoryNotFoundException("Folder proyek tidak ditemukan.");
            }

            if (await CheckApiAsync())
            {
                AddLog("PHP RAG API sudah aktif.");
                return;
            }

            var php = FindExecutable("php.exe");
            if (php is null)
            {
                throw new FileNotFoundException("php.exe tidak ditemukan. Pasang PHP atau tambahkan ke PATH.");
            }

            _apiProcess = StartManagedProcess(
                php,
                _projectRoot,
                "-S",
                "127.0.0.1:8000",
                "-t",
                "public");
            AddLog("Memulai PHP RAG API...");
            await WaitForServiceAsync(CheckApiAsync, _apiProcess, "PHP RAG API");
            AddLog("PHP RAG API siap.");
        }
        catch (Exception exception) when (IsServiceStartException(exception))
        {
            ShowStartError("PHP RAG API", exception);
        }
        finally
        {
            _startingApi = false;
            await RefreshStatusesAsync();
        }
    }

    private Process StartManagedProcess(string executable, string workingDirectory, params string[] arguments)
    {
        var startInfo = new ProcessStartInfo
        {
            FileName = executable,
            WorkingDirectory = workingDirectory,
            UseShellExecute = false,
            CreateNoWindow = true,
            WindowStyle = ProcessWindowStyle.Hidden,
        };
        foreach (var argument in arguments)
        {
            startInfo.ArgumentList.Add(argument);
        }

        var process = Process.Start(startInfo)
            ?? throw new InvalidOperationException($"Gagal memulai proses {Path.GetFileName(executable)}.");
        process.EnableRaisingEvents = true;
        process.Exited += (_, _) =>
        {
            if (IsDisposed || !IsHandleCreated)
            {
                return;
            }

            BeginInvoke(() =>
            {
                AddLog($"{Path.GetFileName(executable)} berhenti (exit code {process.ExitCode}).");
                _ = RefreshStatusesAsync();
            });
        };
        return process;
    }

    private static async Task WaitForServiceAsync(
        Func<Task<bool>> isAvailable,
        Process process,
        string serviceName)
    {
        for (var attempt = 0; attempt < 30; attempt++)
        {
            if (await isAvailable())
            {
                return;
            }

            if (process.HasExited)
            {
                throw new InvalidOperationException(
                    $"{serviceName} berhenti saat proses startup (exit code {process.ExitCode}).");
            }

            await Task.Delay(500);
        }

        throw new TimeoutException($"{serviceName} belum merespons setelah 15 detik.");
    }

    private async Task StopServiceAsync(bool isOllama)
    {
        var process = isOllama ? _ollamaProcess : _apiProcess;
        if (!IsProcessRunning(process))
        {
            AddLog("Tidak ada proses yang dimulai aplikasi untuk dihentikan.");
            await RefreshStatusesAsync();
            return;
        }

        var serviceName = isOllama ? "Ollama" : "PHP RAG API";
        var stopButton = isOllama ? _stopOllamaButton : _stopApiButton;
        stopButton.Enabled = false;
        try
        {
            process!.Kill(entireProcessTree: true);
            await process.WaitForExitAsync();
            AddLog($"{serviceName} dihentikan.");
        }
        catch (InvalidOperationException)
        {
            AddLog($"{serviceName} sudah berhenti.");
        }
        catch (System.ComponentModel.Win32Exception exception)
        {
            MessageBox.Show(
                this,
                $"Tidak dapat menghentikan {serviceName}: {exception.Message}",
                "Gagal menghentikan layanan",
                MessageBoxButtons.OK,
                MessageBoxIcon.Error);
        }
        finally
        {
            await RefreshStatusesAsync();
        }
    }

    private void ShowStartError(string serviceName, Exception exception)
    {
        AddLog($"Gagal menjalankan {serviceName}: {exception.Message}");
        MessageBox.Show(
            this,
            $"Gagal menjalankan {serviceName}:{Environment.NewLine}{exception.Message}",
            "Gagal menjalankan layanan",
            MessageBoxButtons.OK,
            MessageBoxIcon.Error);
    }

    private static bool IsServiceStartException(Exception exception) =>
        exception is FileNotFoundException
            or DirectoryNotFoundException
            or InvalidOperationException
            or System.ComponentModel.Win32Exception
            or TimeoutException
            or UnauthorizedAccessException;

    private void AddLog(string message)
    {
        if (IsDisposed || !IsHandleCreated)
        {
            return;
        }

        if (InvokeRequired)
        {
            BeginInvoke(() => AddLog(message));
            return;
        }

        _activityLog.AppendText($"[{DateTime.Now:HH:mm:ss}] {message}{Environment.NewLine}");
        if (_activityLog.Lines.Length > 200)
        {
            _activityLog.Lines = _activityLog.Lines[^200..];
        }
    }

    private static Label CreateStatusLabel() => new()
    {
        AutoEllipsis = true,
        Font = new Font("Segoe UI Semibold", 10F),
    };

    private static bool IsProcessRunning(Process? process)
    {
        if (process is null)
        {
            return false;
        }

        try
        {
            return !process.HasExited;
        }
        catch (InvalidOperationException)
        {
            return false;
        }
    }

    private static string? FindExecutable(string executableName)
    {
        var path = Environment.GetEnvironmentVariable("PATH") ?? string.Empty;
        foreach (var directory in path.Split(Path.PathSeparator, StringSplitOptions.RemoveEmptyEntries))
        {
            var candidate = Path.Combine(directory.Trim('"'), executableName);
            if (File.Exists(candidate))
            {
                return candidate;
            }
        }

        return null;
    }

    private static bool IsOnPath(string executablePath)
    {
        var executableName = Path.GetFileName(executablePath);
        return FindExecutable(executableName) is not null;
    }

    private static string? FindProjectRoot()
    {
        var startingPoints = new[] { AppContext.BaseDirectory, Environment.CurrentDirectory };
        foreach (var startingPoint in startingPoints)
        {
            var directory = new DirectoryInfo(startingPoint);
            while (directory is not null)
            {
                if (File.Exists(Path.Combine(directory.FullName, "composer.json"))
                    && File.Exists(Path.Combine(directory.FullName, "public", "index.php")))
                {
                    return directory.FullName;
                }

                directory = directory.Parent;
            }
        }

        return null;
    }
}
