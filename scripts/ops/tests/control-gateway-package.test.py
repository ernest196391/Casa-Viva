import ast
import io
import pathlib
import tarfile
import types
import unittest
from unittest.mock import Mock

SOURCE = pathlib.Path(__file__).resolve().parents[1] / "cv-ops-bridge.py"

class PackageTest(unittest.TestCase):
    def run_fixture(self, gateway=True, missing=None):
        node = next(n for n in ast.parse(SOURCE.read_text()).body
                    if isinstance(n, ast.FunctionDef) and n.name == "action_deploy_control_web")
        files = {"index.php": b"Casa Viva Control OS" + (b" gateway-policy.php" if gateway else b""),
                 "app.js": b"function render", "style.css": b"--green",
                 "gateway-policy.php": b"function cv_gateway_read",
                 "gateway-mcp.php": b"function cv_gateway_mcp",
                 "gateway-http.php": b"function cv_gateway_http"}
        if missing:
            del files[missing]
        def fetch(url, timeout):
            return io.BytesIO(files[url.rsplit("/", 1)[-1]])
        run = Mock(return_value=types.SimpleNamespace(stdout=b"", stderr=b"", returncode=0))
        env = dict(io=io, tarfile=tarfile, time=__import__("time"),
                   urllib=types.SimpleNamespace(request=types.SimpleNamespace(urlopen=fetch)),
                   subprocess=types.SimpleNamespace(run=run), WP_SSH=["mock"], MAX_OUTPUT=1000)
        exec(compile(ast.Module(body=[node], type_ignores=[]), str(SOURCE), "exec"), env)
        result = env["action_deploy_control_web"]({"sha":"a"*40})
        return result, run, files
    def test_gateway(self):
        result, run, files = self.run_fixture()
        self.assertEqual(result["returncode"], 0)
        with tarfile.open(fileobj=io.BytesIO(run.call_args.kwargs["input"])) as archive:
            self.assertEqual(set(archive.getnames()), set(files))
            for name, body in files.items():
                self.assertEqual(archive.extractfile(name).read(), body)
        for name in files:
            self.assertIn(name, run.call_args.args[0][-1])
    def test_legacy(self):
        result, run, _ = self.run_fixture(False)
        self.assertEqual(result["returncode"], 0)
        with tarfile.open(fileobj=io.BytesIO(run.call_args.kwargs["input"])) as archive:
            self.assertEqual(set(archive.getnames()), {"index.php","app.js","style.css"})
    def test_missing(self):
        result, run, _ = self.run_fixture(missing="gateway-http.php")
        self.assertNotEqual(result["returncode"], 0)
        run.assert_not_called()

if __name__ == "__main__":
    unittest.main()
