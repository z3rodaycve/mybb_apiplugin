"""

Authentication Plugin (apiplugin)
---------------------------------
Below is a Python program example demonstrating basic HWID parsing and authentication with MyBB. 
It is intended for learning purposes only, as the code is not secure and can be easily bypassed. 

"""

import win32com.client
import requests
import json

# Required variables for Authentication
request_url = '' # Enter your MyBB URL here, pointing to the authentication.php endpoint (example: localhost/authentication.php)
appsecret = '' # Enter your Application Secret from the MyBB Authentication Plugin settings

def get_hwid():
    """
        Authentication Plugin (apiplugin) - HWID Parsing
        => parses CPU ID, motherboard ID, and RAM ID
    """
    res_hwid = ""
    wmi = win32com.client.GetObject("winmgmts:")

    for cpu in wmi.ExecQuery("Select ProcessorId From Win32_Processor"):
        res_hwid += cpu.ProcessorId
        break

    for board in wmi.ExecQuery("Select SerialNumber From Win32_BaseBoard"):
        res_hwid += board.SerialNumber
        break

    for ram in wmi.ExecQuery("Select SerialNumber From Win32_PhysicalMemory"):
        res_hwid += ram.SerialNumber
        break

    return res_hwid
def check_authentication(api_key):
    """
        Authentication Plugin (apiplugin) - Authentication
        => sends a POST request to the endpoint specified in the `request_url` variable with user's HWID
    """
    r_body = {
        "authentication": api_key,
        "hwid": get_hwid(),
        "appsecret": appsecret
    }

    r_request = requests.post(url=request_url, data=r_body)
    return r_request.text

api_key = input("Enter your authentication key:       ")
status = check_authentication(api_key)
status_js = json.loads(status)

"""
    Authentication Plugin (apiplugin) – Authentication Response Handling
    => outputs a message based on the value returned by the `check_authentication()` function

Note:
The code below can be rewritten using match statements; however, this requires Python 3.10+
"""
if status_js["status"] == 0:
    print("The authentication key you entered is invalid. Please check it and try again.")
elif status_js["status"] == 2:
    print("HWID mismatch detected. Your HWID does not match the one assigned to the authentication key.\nPlease try again or reset your HWID onsite.")
elif status_js["status"] == 3:
    print("The provided Application Secret is invalid. Please verify it and try again.")
elif status_js["status"] == 4:
    print("Application Secret is missing. Have you configured it correctly?")
else:
    print(f'Welcome, {status_js["mybb_username"]} {status_js["mybb_email"]}!')
    print(f'[LOG] Your last forum login was from IP {status_js["mybb_lastip"]}')

stop_program = input('Press any key to end the program.')