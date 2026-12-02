#!/usr/bin/env python3
"""Drive figcraft-cli MCP headless server over stdio."""

import base64
import json
import subprocess
import sys


class Fig:
    def __init__(self):
        self.p = subprocess.Popen(
            ["figcraft-cli", "mcp"],
            stdin=subprocess.PIPE,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            text=True,
            bufsize=1,
        )
        self._id = 0
        self._rpc(
            "initialize",
            {
                "protocolVersion": "2024-11-05",
                "capabilities": {},
                "clientInfo": {"name": "karima-ds-builder", "version": "1.0"},
            },
        )
        self._send({"jsonrpc": "2.0", "method": "notifications/initialized"})

    def _send(self, msg):
        self.p.stdin.write(json.dumps(msg) + "\n")
        self.p.stdin.flush()

    def _rpc(self, method, params=None):
        self._id += 1
        msg = {"jsonrpc": "2.0", "id": self._id, "method": method}
        if params is not None:
            msg["params"] = params
        self._send(msg)
        while True:
            line = self.p.stdout.readline()
            if not line:
                err = self.p.stderr.read()
                raise RuntimeError("MCP closed. stderr:\n" + err)
            resp = json.loads(line)
            if resp.get("id") == self._id:
                if "error" in resp:
                    raise RuntimeError(json.dumps(resp["error"], indent=2))
                return resp["result"]

    def tool(self, name, **args):
        result = self._rpc("tools/call", {"name": name, "arguments": args})
        content = result.get("content", [])
        if result.get("isError"):
            raise RuntimeError(json.dumps(content, indent=2)[:4000])
        texts = [c.get("text", "") for c in content if c.get("type") == "text"]
        images = [c for c in content if c.get("type") == "image"]
        if images:
            out = []
            for im in images:
                data = base64.b64decode(im["data"])
                path = args.get("path") or None
                out.append({"bytes": len(data), "b64": im["data"]})
            return {"images": out, "text": texts}
        if not texts:
            return None
        try:
            return json.loads(texts[0])
        except json.JSONDecodeError:
            return texts[0] if len(texts) == 1 else texts

    def close(self):
        try:
            self.p.stdin.close()
        except Exception:
            pass
        self.p.terminate()
        self.p.wait(timeout=10)


def main():
    fig = Fig()
    try:
        print("tool list ok")
    finally:
        fig.close()


if __name__ == "__main__":
    main()