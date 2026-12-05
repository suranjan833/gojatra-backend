# GoJatra Ride-Hailing Backend (Core PHP + MySQL)

Modular, production-ready Core PHP backend architecture for ride-sharing platforms (Ola / Uber / Rapido model).

---

## 📁 Clean Directory Structure

```text
back-end/
├── config/
│   └── database.php                # Database credentials & JWT config
│
├── shared/                         # Reusable Core Components
│   ├── bootstrap.php               # Global bootstrap, error reporting & CORS
│   ├── Database.php                # PDO Singleton with Transaction management
│   ├── Response.php                # Standard JSON response helper (includes 429 Too Many Requests)
│   ├── Validator.php               # Reusable input validation component
│   ├── RateLimiter.php             # 429 Rate Limiting component (IP/Phone based)
│   ├── JWT.php                     # Pure Core PHP JWT encoder & decoder (HS256)
│   ├── Auth.php                    # Auth provider, role guards & revocation
│   └── Cors.php                    # CORS handler
│
├── database/
│   └── schema.sql                  # MySQL Schema (Users, Saved Places, Riders, Rides, Wallets, Txns, Revoked Tokens, OTPs, Rate Limits)
│
├── app/
│   └── api/
│       ├── user/                   # USER APP (Customer / Passenger)
│       │   └── auth/
│       │       ├── check_user.php  # POST: 1. Checks phone & GENERATES dev OTP
│       │       ├── resend_otp.php  # POST: Resends a fresh dev OTP
│       │       ├── verify_otp.php  # POST: 2. Verifies OTP for login (moves to Home)
│       │       ├── register.php    # POST: 3. Verifies OTP & Registers user (moves to Home)
│       │       ├── login.php       # POST: Password fallback login
│       │       ├── profile.php     # GET / PUT: Customer profile, saved places, emergency contact
│       │       ├── refresh.php     # POST: Refresh JWT token
│       │       └── logout.php      # POST: Revoke / Blacklist JWT token
│       │
│       └── rider/                  # RIDER PART (Driver / Captain) - [Next phase]
│           └── auth/
│
└── admin/
    └── api/
        └── auth/
            ├── login.php           # POST: Admin login
            └── profile.php         # GET / PUT: Admin profile
```
