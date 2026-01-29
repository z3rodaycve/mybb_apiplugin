using System.Net.Http; 
using System.Management; /* required for wmi parsing - get_hwid() function*/
using Newtonsoft.Json.Linq;

/*

Authentication Plugin (apiplugin)
---------------------------------
Below is a C# program example demonstrating basic HWID parsing and authentication with MyBB. 
It is intended for learning purposes only, as the code is not secure and can be easily bypassed. 

*/
namespace AuthenticationCSharp
{
    class Program
    {

        // Required variables for Authentication 
        private static readonly HttpClient client = new HttpClient();
        private static string response;
        private static string request_url = ""; // Enter your MyBB URL here, pointing to the authentication.php endpoint (example: localhost/authentication.php)
        private static string application_secret = ""; // Enter your Application Secret from the MyBB Authentication Plugin settings
        
        async static Task<string> get_hwid()
        {
            /*
                Authentication Plugin (apiplugin) - HWID Parsing
                => parses CPU ID, motherboard ID, and RAM ID
            */

            string res_hwid = "";        
            
            var cpu_id = new ManagementObjectSearcher("Select ProcessorId From Win32_processor");
            ManagementObjectCollection cpu_list = cpu_id.Get();
            
            foreach (ManagementObject mo in cpu_list)
            {
                res_hwid += mo["ProcessorId"].ToString();
                break;
            }

            var motherboard_id = new ManagementObjectSearcher("Select SerialNumber From Win32_BaseBoard");
            ManagementObjectCollection motherboard_list = motherboard_id.Get();

            foreach (ManagementObject mo in motherboard_list)
            {
                res_hwid += mo["SerialNumber"].ToString();
                break;
            }

            var ram_id = new ManagementObjectSearcher("Select SerialNumber From Win32_PhysicalMemory");
            ManagementObjectCollection ram_list = ram_id.Get();
            foreach (ManagementObject mo in ram_list)
            {
                res_hwid += mo["SerialNumber"].ToString();
                break;
            }
            return res_hwid;
        }

        async static Task<string> check_authentication(string api_key)
        {
            /*
                Authentication Plugin (apiplugin) - Authentication
                => sends a POST request to the endpoint specified in the `request_url` variable with user's HWID
            */
            var post_data = new Dictionary<string, string>()
            {
                ["authentication"] = api_key,
                ["hwid"] = await get_hwid(),
                ["appsecret"] = application_secret
            };

            var post_content = new FormUrlEncodedContent(post_data);
            var response = await client.PostAsync(request_url, post_content);
            var response_str = await response.Content.ReadAsStringAsync();
            return response_str;
        }

        static async Task Main(string[] args)
        {
            /*
                Authentication Plugin (apiplugin) – Authentication Response Handling
                => outputs a message based on the value returned by the `check_authentication()` function
            */

            string api_key;

            Console.Write("Enter your authentication key: ");
            api_key = Console.ReadLine();
            Console.WriteLine("\n");

            response = await check_authentication(api_key);
            dynamic response_json = JObject.Parse(response);

            switch ((int)response_json.status)
            {
                case 0:
                    Console.WriteLine("The authentication key you entered is invalid. Please check it and try again.\n");
                    break;

                case 1:
                    Console.WriteLine("Welcome, {0} ({1})!", response_json.mybb_username, response_json.mybb_email);
                    Console.WriteLine("[LOG] Your last login was from IP {0}\n", response_json.mybb_lastip);
                    break;

                case 2:
                    Console.WriteLine("HWID mismatch detected. Your HWID does not match the one assigned to the authentication key.\nPlease try again or reset your HWID onsite.\n");
                    break;

                case 3:
                    Console.WriteLine("The provided Application Secret is invalid. Please verify it and try again.\n");
                    break;

                case 4:
                    Console.WriteLine("Application Secret is missing. Have you configured it correctly?\n");
                    break;
            }
            Console.Write("Press any key to end the program.");
            Console.ReadLine();
        }
    }
}