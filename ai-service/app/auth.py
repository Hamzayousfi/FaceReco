"""Bearer-token authentication for the private ``/v1`` API."""

from __future__ import annotations

import hashlib
import hmac

from fastapi import HTTPException, Request, status

_UNAUTHORIZED_HEADERS = {"WWW-Authenticate": "Bearer"}


def _digest(value: str) -> bytes:
    return hashlib.sha256(value.encode("utf-8", errors="surrogatepass")).digest()


def tokens_match(presented: str, expected: str) -> bool:
    """Constant-time comparison.

    Both sides are hashed first so the comparison always runs over equal-length
    inputs and its duration depends on neither the token's content nor length.
    """
    return hmac.compare_digest(_digest(presented), _digest(expected))


def require_token(request: Request) -> None:
    """FastAPI dependency: reject the request unless it carries the service token."""
    expected = request.app.state.settings.service_token.get_secret_value()

    header = request.headers.get("Authorization")
    if not header:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Missing bearer token.",
            headers=_UNAUTHORIZED_HEADERS,
        )

    scheme, _, presented = header.partition(" ")
    presented = presented.strip()
    # Always run the comparison, even for a malformed header.
    valid = tokens_match(presented, expected)
    if scheme.lower() != "bearer" or not presented or not valid:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Invalid bearer token.",
            headers=_UNAUTHORIZED_HEADERS,
        )
